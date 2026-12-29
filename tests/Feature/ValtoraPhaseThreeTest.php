<?php

namespace Tests\Feature;

use App\Models\ApprovalItem;
use App\Models\Lead;
use App\Models\ProspectAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProspectAnalyzerService;
use Database\Seeders\ValtoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ValtoraPhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ValtoraSeeder::class);
    }

    public function test_track_a_store_preview_auto_selected_rendered_and_tracked(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Amaka Obi',
            'business_name' => 'Amaka Luxury Wigs',
            'phone' => '+2348035550901',
            'website_url' => 'https://amakawigs.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        $shopifyHtml = <<<HTML
        <html><head>
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <meta property="og:title" content="Bone Straight 24 Inch Wig">
          <script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Bone Straight 24 Inch","offers":{"price":"85000","priceCurrency":"NGN"}}</script>
        </head><body>
          <script src="https://cdn.shopify.com/s/files/theme.js"></script>
          <button>Add to Cart</button> ₦85,000
        </body></html>
        HTML;

        Http::fake([
            'amakawigs.ng/*' => Http::response($shopifyHtml, 200),
            'amakawigs.ng' => Http::response($shopifyHtml, 200),
        ]);

        $analyzer = app(ProspectAnalyzerService::class);
        $asset = $analyzer->buildAssetForLead($social, $lead);

        $this->assertEquals('store_preview', $asset->variant);
        $this->assertEquals('Shopify', $asset->source_platform);
        $this->assertTrue((bool) ($asset->findings['has_products'] ?? false));
        $this->assertEquals('store_preview', $lead->fresh()->outreach_variant);

        // Public preview renders cleanly with zero internal branding
        $this->get('/p/' . $asset->token)
            ->assertOk()
            ->assertSee('Amaka Luxury Wigs')
            ->assertSee('Bone Straight 24 Inch')
            ->assertSee('q4i-logo-white-sm.png')
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora', false);

        $this->assertEquals(1, $asset->fresh()->views_count);
        $this->assertNotNull($asset->fresh()->first_viewed_at);

        // Tracked claim CTA redirect
        $res = $this->get('/g/' . $asset->token . '/claim');
        $res->assertStatus(302);
        $this->assertStringContainsString('ref=q4i_' . $asset->token, (string) $res->headers->get('Location'));
        $this->assertEquals(1, $asset->fresh()->cta_clicks_count);

        // 1-page GSM-7 SMS copy includes branded preview link
        $copy = $analyzer->buildOutreachCopy($social, $lead, $asset);
        $this->assertLessThanOrEqual(155, strlen($copy['sms']));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $copy['sms']));
        $this->assertStringContainsString('/p/' . $asset->routeIdentifier(), $copy['sms']);
        $this->get('/p/' . $asset->routeIdentifier())->assertOk();
    }

    public function test_track_b_tech_audit_auto_selected_with_real_gaps_and_tracked(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Kola Adesina',
            'business_name' => 'Kola Interiors',
            'phone' => '+2348095550902',
            'email' => 'hello@kolainteriors.ng',
            'website_url' => 'https://kolainteriors.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        // Plain brochure site: no products, no checkout, no meta description, no WhatsApp, dead links
        $brokenHtml = '<html><head><title>Kola</title></head><body>' . str_repeat('<p>Welcome to Kola Interiors.</p>', 15) . '<a href="#">Contact</a><a href="#">Order</a><a href="#">Pay</a></body></html>';

        Http::fake([
            'kolainteriors.ng*' => Http::response($brokenHtml, 200),
        ]);

        $analyzer = app(ProspectAnalyzerService::class);
        $asset = $analyzer->buildAssetForLead($social, $lead);

        $this->assertEquals('tech_audit', $asset->variant);
        $this->assertLessThan(72, $asset->audit_score);
        $this->assertNotEmpty($asset->findings['gaps'] ?? []);

        $this->get('/a/' . $asset->token)
            ->assertOk()
            ->assertSee('kolainteriors.ng')
            ->assertSee('No Automated Checkout')
            ->assertSee('svg', false)
            ->assertSee('With Q4I')
            ->assertSee('Checkout &amp; Trust', false)
            ->assertSee('Local &amp; Worldwide Delivery', false)
            ->assertDontSee('Shipbubble', false)
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora', false);

        $this->assertEquals(1, $asset->fresh()->views_count);

        $copy = $analyzer->buildOutreachCopy($social, $lead, $asset);
        $this->assertLessThanOrEqual(155, strlen($copy['sms']));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $copy['sms']));
        $this->assertStringContainsString('/a/' . $asset->routeIdentifier(), $copy['sms']);
        $this->assertStringContainsString('/a/' . $asset->routeIdentifier(), $copy['email_body']);
        $this->get('/a/' . $asset->routeIdentifier())->assertOk();
    }

    public function test_ssrf_protection_blocks_private_and_local_urls(): void
    {
        $analyzer = app(ProspectAnalyzerService::class);

        $this->assertFalse($analyzer->isSafePublicUrl('http://127.0.0.1/admin'));
        $this->assertFalse($analyzer->isSafePublicUrl('http://localhost:8000'));
        $this->assertFalse($analyzer->isSafePublicUrl('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse($analyzer->isSafePublicUrl('http://192.168.1.10/'));
        $this->assertFalse($analyzer->isSafePublicUrl('file:///etc/passwd'));
        $this->assertTrue($analyzer->isSafePublicUrl('https://pay.q4iltd.com/social-commerce'));
    }

    public function test_experiments_scoreboard_tab_and_one_click_asset_generation(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::where('tenant_id', $social->id)->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        $this->actingAs($admin)
            ->post("/app/leads/{$lead->id}/generate-asset", ['variant' => 'store_preview'])
            ->assertRedirect();

        $this->assertDatabaseHas('prospect_assets', [
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'variant' => 'store_preview',
        ]);

        $this->assertDatabaseHas('approval_items', [
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
        ]);

        $this->actingAs($admin)
            ->get('/app/leads?tab=experiments')
            ->assertOk()
            ->assertSee('Track A')
            ->assertSee('Track B')
            ->assertSee('Instant Store / Ticket Preview')
            ->assertSee('Conversion &amp; Tech Audit', false);

        $this->actingAs($admin)
            ->get('/app/settings?scope=workspace')
            ->assertOk()
            ->assertSee('Proactive Outreach Playbook');
    }

    public function test_social_seller_hunter_routes_products_to_preview_and_dm_for_price_to_audit(): void
    {
        \App\Models\PlatformSetting::current()->update([
            'google_places_api_key' => null,
            'gemini_api_key' => 'fake-engine-social',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $json = json_encode([
            [
                'business_name' => 'Lekki Lace House',
                'contact_name' => 'Ada',
                'phone' => '+2348034440011',
                'email' => null,
                'social_handle' => 'lekkilacehouse',
                'social_platform' => 'Instagram',
                'website_url' => 'https://instagram.com/lekkilacehouse',
                'city' => 'Lagos, Nigeria',
                'bio_summary' => 'Luxury lace & wigs in Lekki with prices listed in highlights.',
                'dm_for_price' => false,
                'sample_products' => [
                    ['title' => 'Bone Straight 22"', 'price' => 'NGN 90,000'],
                ],
                'signal_note' => 'Active IG wig seller.',
                'grade' => 'A',
                'score' => 91,
                'reasoning' => 'High-ticket IG vendor.',
                'draft_pitch' => 'Hi Ada! Free Q4I Escrow store built for Lekki Lace House.',
                'wa_prefill_text' => 'Hi Q4I! Saw my IG store preview.',
            ],
            [
                'business_name' => 'Gidi Watch Plug',
                'contact_name' => 'Tunde',
                'phone' => '+2348094440022',
                'email' => null,
                'social_handle' => '@gidiwatchplug',
                'social_platform' => 'TikTok',
                'website_url' => 'https://tiktok.com/@gidiwatchplug',
                'city' => 'Lagos, Nigeria',
                'bio_summary' => 'Luxury wristwatches. Bio says DM or WhatsApp for price.',
                'dm_for_price' => true,
                'sample_products' => [],
                'signal_note' => 'Relies on DM for price.',
                'grade' => 'A',
                'score' => 87,
                'reasoning' => 'High fake-alert risk.',
                'draft_pitch' => 'Hi Tunde! Audited @gidiwatchplug on TikTok.',
                'wa_prefill_text' => 'Hi Q4I! Saw my TikTok audit.',
            ],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'steps' => [[
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => $json]],
                ]],
            ], 200),
        ]);

        $res = app(\App\Services\LeadDiscoveryService::class)
            ->discoverForTenant($social, 'wig vendor', 'Lagos, Nigeria', 5, 'social');

        $this->assertEquals('social_search', $res['engine']);
        $this->assertEquals('Instagram & TikTok', $res['engine_label']);
        $this->assertEquals(2, $res['created']);

        // IG seller with products -> Track A store_preview
        $igLead = Lead::where('social_handle', '@lekkilacehouse')->firstOrFail();
        $this->assertEquals('store_preview', $igLead->outreach_variant);
        $igAsset = $igLead->latestAsset;
        $this->get('/p/' . $igAsset->token)
            ->assertOk()
            ->assertSee('@lekkilacehouse')
            ->assertSee('Bone Straight 22"')
            ->assertSee('Luxury lace', false)
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora', false);

        // TikTok seller with DM-for-price & no products -> Track B tech_audit
        $ttLead = Lead::where('social_handle', '@gidiwatchplug')->firstOrFail();
        $this->assertEquals('tech_audit', $ttLead->outreach_variant);
        $ttAsset = $ttLead->latestAsset;
        $this->get('/a/' . $ttAsset->token)
            ->assertOk()
            ->assertSee('Social Selling Audit for')
            ->assertSee('@gidiwatchplug')
            ->assertSee('DM or WhatsApp for price')
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora', false);

        // SMS copy strictly <= 155 pure GSM-7 ASCII chars with short URL
        $analyzer = app(ProspectAnalyzerService::class);
        $smsA = $analyzer->buildOutreachCopy($social, $igLead, $igAsset)['sms'];
        $smsB = $analyzer->buildOutreachCopy($social, $ttLead, $ttAsset)['sms'];
        $this->assertLessThanOrEqual(155, strlen($smsA));
        $this->assertLessThanOrEqual(155, strlen($smsB));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $smsA));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $smsB));
        $this->assertStringContainsString('/p/' . $igAsset->routeIdentifier(), $smsA);
        $this->assertStringContainsString('/a/' . $ttAsset->routeIdentifier(), $smsB);
    }

    public function test_social_url_detector_skips_login_walls_but_allows_bio_links(): void
    {
        $analyzer = app(ProspectAnalyzerService::class);

        $this->assertTrue($analyzer->isSocialNetworkUrl('https://www.instagram.com/q4international/'));
        $this->assertTrue($analyzer->isSocialNetworkUrl('https://tiktok.com/@q4ilimited'));
        $this->assertTrue($analyzer->isSocialNetworkUrl('https://m.facebook.com/q4iltd'));
        $this->assertFalse($analyzer->isSocialNetworkUrl('https://linktr.ee/brandname'));
        $this->assertFalse($analyzer->isSocialNetworkUrl('https://brand.bumpa.shop'));

        $linktree = $analyzer->inspectHtml('<html><head><title>Brand Links</title></head><body><a href="#">Shop</a></body></html>', 'https://linktr.ee/brand', 200, 120);
        $this->assertEquals('Linktree', $linktree['platform']);

        $bumpa = $analyzer->inspectHtml('<html><head><title>Shop</title></head><body>₦15,000 Buy Now</body></html>', 'https://brand.bumpa.shop', 200, 120);
        $this->assertEquals('Bumpa', $bumpa['platform']);
        $this->assertTrue($bumpa['has_products']);
    }

    public function test_dashboard_social_discovery_mode_works_end_to_end(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);
        $this->actingAs($admin)->post('/app/leads/discover', [
            'niche' => 'wig vendor',
            'region' => 'Lagos, Nigeria',
            'source_mode' => 'social',
            'limit' => 4,
        ])->assertRedirect('/app/leads?tab=approvals');

        $this->assertEquals(4, Lead::where('tenant_id', $social->id)->where('source', 'social_search')->count());
        $this->assertGreaterThan(0, ProspectAsset::where('tenant_id', $social->id)->where('variant', 'store_preview')->count());
        $this->assertGreaterThan(0, ProspectAsset::where('tenant_id', $social->id)->where('variant', 'tech_audit')->count());
    }

    public function test_shopify_products_json_and_authentic_storefront_ui_render(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Russul Boutique',
            'business_name' => 'Russul Boutique',
            'phone' => '+2348035550911',
            'city' => 'Lagos, Nigeria',
            'website_url' => 'https://russul.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        $shopifyHtml = '<html><head><meta name="description" content="Classic menswear & tailored shirts in Lagos."><img class="site-logo" src="//cdn.shopify.com/russul/logo.png" alt="Russul Logo"></head><body><script src="https://cdn.shopify.com/theme.js"></script><button>Add to Cart</button> ₦34,999</body></html>';

        Http::fake([
            'https://russul.ng/products.json*' => Http::response([
                'products' => [
                    [
                        'title' => 'Classic Linen Shirt',
                        'product_type' => 'Shirts',
                        'variants' => [['price' => '34999.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/linen-shirt.jpg']],
                    ],
                    [
                        'title' => 'Tailored Chinos Navy',
                        'product_type' => 'Trousers',
                        'variants' => [['price' => '42000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/chinos.jpg']],
                    ],
                    [
                        'title' => 'Oxford Loafers Black',
                        'product_type' => 'Shoes',
                        'variants' => [['price' => '68000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/loafers.jpg']],
                    ],
                ],
            ], 200),
            'russul.ng*' => Http::response($shopifyHtml, 200),
        ]);

        $asset = app(ProspectAnalyzerService::class)->buildAssetForLead($social, $lead);

        $this->assertEquals('store_preview', $asset->variant);
        $this->assertEquals('https://cdn.shopify.com/russul/logo.png', $asset->findings['store_logo']);
        $this->assertCount(3, $asset->findings['products']);

        $this->get('/p/' . $asset->token)
            ->assertOk()
            ->assertSee('Classic Linen Shirt')
            ->assertSee('https://cdn.shopify.com/russul/linen-shirt.jpg', false)
            ->assertSee('Tailored Chinos Navy')
            ->assertSee('Oxford Loafers Black')
            ->assertSee('Shop on WhatsApp')
            ->assertSee('Dispute-Free')
            ->assertSee('Every purchase is 100% protected by')
            ->assertSee('Q4I Social Commerce Escrow');
    }

    public function test_woocommerce_and_dom_image_scraper_extract_real_photos_and_skip_icons(): void
    {
        $analyzer = app(ProspectAnalyzerService::class);

        $domHtml = <<<HTML
        <html><head><title>Lagos Kicks</title></head><body>
          <img class="brand-logo" src="/images/logo.png" alt="Lagos Kicks Logo" width="200" height="80">
          <img src="/icons/whatsapp.svg" alt="WhatsApp" width="24" height="24">
          <div class="product-card">
            <img src="/media/airforce1.jpg" alt="White Air Force 1" width="400" height="400">
            <h3>White Air Force 1</h3>
            <span>₦45,000</span>
          </div>
          <div class="product-card">
            <img data-src="//cdn.lagoskicks.ng/media/dunk-low.jpg" alt="Panda Dunk Low" width="400" height="400">
            <h3>Panda Dunk Low</h3>
            <span>₦52,000</span>
          </div>
        </body></html>
        HTML;

        $res = $analyzer->inspectHtml($domHtml, 'https://lagoskicks.ng', 200, 320);

        $this->assertEquals('https://lagoskicks.ng/images/logo.png', $res['store_logo']);
        $this->assertTrue($res['has_products']);
        $this->assertCount(2, $res['products']);
        $this->assertEquals('https://lagoskicks.ng/media/airforce1.jpg', $res['products'][0]['image']);
        $this->assertEquals('₦45,000', $res['products'][0]['price']);
        $this->assertEquals('https://cdn.lagoskicks.ng/media/dunk-low.jpg', $res['products'][1]['image']);
        $this->assertEquals('₦52,000', $res['products'][1]['price']);
    }

    public function test_shopify_width_placeholder_and_collections_all_fallbacks_and_logo_exclusion(): void
    {
        $analyzer = app(ProspectAnalyzerService::class);
        $this->assertEquals(
            'https://cdn.shopify.com/s/files/1/shirt_600x.jpg',
            $analyzer->resolveUrl('//cdn.shopify.com/s/files/1/shirt_{width}x.jpg', 'https://russulboutique.com')
        );
        $this->assertEquals(
            'https://cdn.shopify.com/s/files/1/chinos_600x.jpg',
            $analyzer->resolveUrl('//cdn.shopify.com/s/files/1/chinos_%7Bwidth%7Dx.jpg', 'https://russulboutique.com')
        );

        // Generic homepage og:image logo must NOT be turned into a fake product card
        $logoOnlyHtml = <<<HTML
        <html><head>
          <meta property="og:title" content="Russul Boutique- Classic mens online clothing store in Lagos,Nig">
          <meta property="og:image" content="https://www.russulboutique.com/cdn/shop/files/russul_brand.png">
        </head><body>
          <script src="/cdn/shop/t/12/assets/theme.js"></script>
          <button>Add to Cart</button> ₦34,999
        </body></html>
        HTML;

        $inspected = $analyzer->inspectHtml($logoOnlyHtml, 'https://www.russulboutique.com', 200, 300);
        $this->assertEquals('Shopify', $inspected['platform']);
        $this->assertEquals('https://www.russulboutique.com/cdn/shop/files/russul_brand.png', $inspected['store_logo']);
        $this->assertEmpty($inspected['products']);

        // Fallback 1: root /products.json returns 404, /collections/all/products.json succeeds
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead1 = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Russul Boutique',
            'business_name' => 'Russul Boutique',
            'phone' => '+2348035550921',
            'city' => 'Lagos, Nigeria',
            'website_url' => 'https://russul-fallback1.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        Http::fake([
            'https://russul-fallback1.ng/products.json*' => Http::response([], 404),
            'https://russul-fallback1.ng/collections/all/products.json*' => Http::response([
                'products' => [
                    [
                        'title' => 'Executive White Shirt',
                        'variants' => [['price' => '32000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/exec-shirt.jpg']],
                    ],
                    [
                        'title' => 'Slim Fit Suit Charcoal',
                        'variants' => [['price' => '125000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/suit.jpg']],
                    ],
                ],
            ], 200),
            'russul-fallback1.ng*' => Http::response($logoOnlyHtml, 200),
        ]);

        $asset1 = $analyzer->buildAssetForLead($social, $lead1);
        $this->assertEquals('Shopify', $asset1->source_platform);
        $this->assertCount(2, $asset1->findings['products']);
        $this->assertEquals('Executive White Shirt', $asset1->findings['products'][0]['title']);

        // Fallback 2: both JSON endpoints return 404, /collections/all HTML DOM fallback scrapes lazy {width} images
        $lead2 = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Russul DOM Fallback',
            'business_name' => 'Russul DOM Fallback',
            'phone' => '+2348035550922',
            'city' => 'Lagos, Nigeria',
            'website_url' => 'https://russul-fallback2.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        $collectionHtml = <<<HTML
        <html><body>
          <div class="grid__item product-card">
            <img data-src="//cdn.shopify.com/s/files/1/polo_{width}x.jpg" alt="Pique Polo Navy">
            <h3><a href="/products/pique-polo-navy">Pique Polo Navy</a></h3>
            <span>₦28,500</span>
          </div>
          <div class="grid__item product-card">
            <picture>
              <source data-srcset="//cdn.shopify.com/s/files/1/trouser_400x.jpg 400w, //cdn.shopify.com/s/files/1/trouser_800x.jpg 800w">
              <img src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==" alt="Pleated Trouser Grey">
            </picture>
            <h3><a href="/products/pleated-trouser-grey">Pleated Trouser Grey</a></h3>
            <span>₦44,000</span>
          </div>
        </body></html>
        HTML;

        Http::fake([
            '*/products.json*' => Http::response([], 404),
            'https://russul-fallback2.ng/collections/all' => Http::response($collectionHtml, 200),
            'https://www.russul-fallback2.ng/*' => Http::response([], 404),
            'https://russul-fallback2.ng*' => Http::response($logoOnlyHtml, 200),
        ]);

        $asset2 = $analyzer->buildAssetForLead($social, $lead2);
        $this->assertCount(2, $asset2->findings['products']);
        $this->assertEquals('https://cdn.shopify.com/s/files/1/polo_600x.jpg', $asset2->findings['products'][0]['image']);
        $this->assertEquals('https://cdn.shopify.com/s/files/1/trouser_800x.jpg', $asset2->findings['products'][1]['image']);
    }

    public function test_rebuild_updates_existing_asset_in_place_and_artisan_command_refreshes_by_token(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Russul Boutique',
            'business_name' => 'Russul Boutique',
            'phone' => '+2348035550933',
            'city' => 'Lagos, Nigeria',
            'website_url' => 'https://russul-rebuild.ng',
            'source' => 'google_places',
            'stage' => 'approval_pending',
        ]);

        $asset = ProspectAsset::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'token' => 'txjasx4d',
            'variant' => 'store_preview',
            'source_url' => 'https://russul-rebuild.ng',
            'source_platform' => 'Shopify',
            'audit_score' => 70,
            'views_count' => 3,
            'findings' => [
                'platform' => 'Shopify',
                'domain' => 'russul-rebuild.ng',
                'has_products' => true,
                'products' => [['title' => 'Old Logo Card', 'price' => '₦34,999', 'image' => 'https://old.example/logo.png']],
                'gaps' => [],
            ],
        ]);

        ApprovalItem::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'type' => 'outbound_pitch',
            'channel' => 'sms',
            'title' => '[Track A · Preview] Russul Boutique',
            'draft_content' => 'Old draft',
            'status' => 'pending',
        ]);

        Http::fake([
            'https://russul-rebuild.ng/products.json*' => Http::response([
                'products' => [
                    [
                        'title' => 'Italian Wool Suit',
                        'variants' => [['price' => '180000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/wool-suit.jpg']],
                    ],
                    [
                        'title' => 'Suede Penny Loafers',
                        'variants' => [['price' => '75000.00']],
                        'images' => [['src' => 'https://cdn.shopify.com/russul/suede-loafers.jpg']],
                    ],
                ],
            ], 200),
            'russul-rebuild.ng*' => Http::response('<html><head></head><body><script src="/cdn/shop/t/1/assets/theme.js"></script><button>Add to Cart</button> ₦180,000</body></html>', 200),
        ]);

        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);

        $this->actingAs($admin)
            ->post("/app/leads/{$lead->id}/generate-asset", [
                'variant' => 'store_preview',
                'rebuild' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', fn ($msg) => str_contains($msg, '/p/russul-boutique') && str_contains($msg, '2 real product photo(s)'));

        // Exact same token & view count preserved, branded slug backfilled, legacy token still works
        $this->assertEquals(1, ProspectAsset::where('lead_id', $lead->id)->count());
        $this->assertEquals(1, ApprovalItem::where('lead_id', $lead->id)->count());

        $fresh = $asset->fresh();
        $this->assertEquals('txjasx4d', $fresh->token);
        $this->assertEquals('russul-boutique', $fresh->slug);
        $this->get('/p/txjasx4d')->assertOk();
        $this->get('/p/russul-boutique')->assertOk();
        $this->assertEquals(3, $fresh->views_count);
        $this->assertCount(2, $fresh->findings['products']);
        $this->assertEquals('Italian Wool Suit', $fresh->findings['products'][0]['title']);

        // Artisan command refreshes single token cleanly in-place
        $this->artisan('q4i:refresh-assets', ['--token' => 'txjasx4d'])
            ->assertSuccessful()
            ->expectsOutputToContain('txjasx4d')
            ->expectsOutputToContain('Refreshed 1 prospect asset(s) in-place.');
    }

    public function test_unpriced_category_tiles_do_not_block_products_json_and_shipbubble_is_replaced_by_worldwide_delivery(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Russul Boutique',
            'business_name' => 'Russul Boutique',
            'phone' => '+2348035550944',
            'city' => 'Lagos, Nigeria',
            'website_url' => 'https://russul-tiles.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        // 4 unpriced ALL-CAPS category tiles + 2 priced shirts = 6 DOM items, but only 2 priced!
        $homepageHtml = <<<HTML
        <html><head>
          <meta name="description" content="Russul boutique is the best classic mens online clothing store in Lagos, Nigeria. Our discount online shopping mall provides affordable Nigerian menswear for every occasion.">
        </head><body>
          <script src="/cdn/shop/t/1/assets/theme.js"></script>
          <div class="product-card"><img src="/cdn/shop/wardrobe.jpg" alt="WARDROBE"></div>
          <div class="product-card"><img src="/cdn/shop/shoes.jpg" alt="SHOES"></div>
          <div class="product-card"><img src="/cdn/shop/shirts.jpg" alt="SHIRTS"></div>
          <div class="product-card"><img src="/cdn/shop/accessories.jpg" alt="ACCESSORIES"></div>
          <div class="product-card"><img src="/cdn/shop/shirt1.jpg" alt="PRL Check Blue"><span>₦34,999.00</span></div>
          <div class="product-card"><img src="/cdn/shop/shirt2.jpg" alt="PRL Check Green"><span>₦34,999.00</span></div>
          <button>Add to Cart</button>
        </body></html>
        HTML;

        Http::fake([
            'https://russul-tiles.ng/products.json*' => Http::response([
                'products' => [
                    ['title' => 'Linen Shirt White', 'variants' => [['price' => '34999.00']], 'images' => [['src' => 'https://cdn.shopify.com/r/1.jpg']]],
                    ['title' => 'Tailored Chinos Khaki', 'variants' => [['price' => '42000.00']], 'images' => [['src' => 'https://cdn.shopify.com/r/2.jpg']]],
                    ['title' => 'Oxford Shoe Brown', 'variants' => [['price' => '68000.00']], 'images' => [['src' => 'https://cdn.shopify.com/r/3.jpg']]],
                    ['title' => 'Silk Tie Navy', 'variants' => [['price' => '18000.00']], 'images' => [['src' => 'https://cdn.shopify.com/r/4.jpg']]],
                ],
            ], 200),
            'russul-tiles.ng*' => Http::response($homepageHtml, 200),
        ]);

        $analyzer = app(ProspectAnalyzerService::class);
        $asset = $analyzer->buildAssetForLead($social, $lead);

        // Must have upgraded via /products.json instead of stopping at the 6 DOM items (4 unpriced tiles)
        $this->assertCount(4, $asset->findings['products']);
        $this->assertEquals('Linen Shirt White', $asset->findings['products'][0]['title']);
        $this->assertEquals('₦34,999', $asset->findings['products'][0]['price']);
        // Description truncated at word boundary with ellipsis
        $this->assertStringEndsWith('...', $asset->findings['store_description']);

        // Storefront preview hides Shipbubble and promotes Local & Worldwide Delivery
        $this->get('/p/' . $asset->token)
            ->assertOk()
            ->assertSee('Local &amp; Worldwide Delivery', false)
            ->assertDontSee('Shipbubble', false);

        // Outreach email highlights worldwide shipping and does not name Shipbubble
        $copy = $analyzer->buildOutreachCopy($social, $lead, $asset);
        $this->assertStringContainsStringIgnoringCase('worldwide', $copy['email_body']);
        $this->assertStringNotContainsStringIgnoringCase('shipbubble', $copy['email_body']);

        // AI Closer handles worldwide shipping question without naming Shipbubble
        $conv = \App\Models\Conversation::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'channel' => 'whatsapp',
            'status' => 'ai_active',
        ]);
        \App\Models\PlatformSetting::current()->update(['gemini_api_key' => null]);
        $social->update(['gemini_api_key' => null]);
        $reply = app(\App\Services\GeminiAgentService::class)->generateCloserReply($social, $lead, $conv, 'Can you ship internationally to UK buyers?');
        $this->assertStringContainsStringIgnoringCase('worldwide', $reply['reply']);
        $this->assertStringNotContainsStringIgnoringCase('shipbubble', $reply['reply']);
    }

    public function test_admin_preview_and_link_bots_do_not_trigger_prospect_tracking_while_real_visitors_record_device_and_ip(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Jaytees Abuja',
            'business_name' => 'Jaytees Women Clothes',
            'phone' => '+2348035550999',
            'website_url' => 'https://jayteesclothing.com',
            'source' => 'google_places',
            'stage' => 'approval_pending',
        ]);

        $previewAsset = ProspectAsset::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'token' => 'prevtest',
            'variant' => 'store_preview',
            'source_url' => 'https://jayteesclothing.com',
            'source_platform' => 'Shopify',
            'audit_score' => 80,
            'findings' => ['platform' => 'Shopify', 'domain' => 'jayteesclothing.com', 'has_products' => true, 'products' => [], 'gaps' => []],
        ]);

        $auditAsset = ProspectAsset::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'token' => 'audittest',
            'variant' => 'tech_audit',
            'source_url' => 'https://jayteesclothing.com',
            'source_platform' => 'Website',
            'audit_score' => 38,
            'findings' => ['platform' => 'Website', 'domain' => 'jayteesclothing.com', 'has_products' => false, 'products' => [], 'gaps' => [['title' => 'Missing HTTPS', 'severity' => 'high', 'detail' => 'No SSL.', 'q4i_fix' => 'Auto SSL.']]],
        ]);

        // 1. Logged-in admin opening /p/, /a/, and /g/ -> shows Admin Preview badge, zero tracking!
        $this->actingAs($admin)->get('/p/prevtest')
            ->assertOk()
            ->assertSee('Admin Preview · Views Not Tracked');

        $this->actingAs($admin)->get('/a/audittest')
            ->assertOk()
            ->assertSee('Admin Preview · Not Tracked');

        $this->actingAs($admin)->get('/g/prevtest/claim')
            ->assertStatus(302);

        $this->assertEquals(0, $previewAsset->fresh()->views_count);
        $this->assertEquals(0, $previewAsset->fresh()->cta_clicks_count);
        $this->assertNull($previewAsset->fresh()->first_viewed_at);
        $this->assertEquals(0, $auditAsset->fresh()->views_count);
        $this->assertEquals(0, \App\Models\AgentActivity::where('category', 'engagement')->count());

        // 2. Guest with ?preview=1 or WhatsApp/Facebook link-preview crawlers -> zero tracking!
        auth()->logout();
        $this->get('/p/prevtest?preview=1')->assertOk()->assertSee('Admin Preview');
        $this->withHeaders(['User-Agent' => 'WhatsApp/2.23.20.0 A'])->get('/a/audittest')->assertOk();
        $this->withHeaders(['User-Agent' => 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'])->get('/a/audittest')->assertOk();

        $this->assertEquals(0, $previewAsset->fresh()->views_count);
        $this->assertEquals(0, $auditAsset->fresh()->views_count);
        $this->assertEquals(0, \App\Models\AgentActivity::where('category', 'engagement')->count());

        // 3. Real unauthenticated prospect on iPhone Safari -> tracked with device, browser, and IP!
        $iphoneUa = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';
        $this->withHeaders(['User-Agent' => $iphoneUa])
            ->get('/a/audittest')
            ->assertOk()
            ->assertDontSee('Admin Preview');

        $freshAudit = $auditAsset->fresh();
        $this->assertEquals(1, $freshAudit->views_count);
        $this->assertEquals('iPhone (iOS)', $freshAudit->findings['last_visitor']['device']);
        $this->assertEquals('Safari', $freshAudit->findings['last_visitor']['browser']);

        $log = \App\Models\AgentActivity::where('category', 'engagement')->firstOrFail();
        $this->assertStringContainsString('Prospect Opened Conversion & Tech Audit: Jaytees Women Clothes', $log->title);
        $this->assertStringContainsString('Real prospect (+2348035550999)', $log->details);
        $this->assertStringContainsString('iPhone (iOS)', $log->details);
        $this->assertStringContainsString('Safari', $log->details);
        $this->assertStringContainsString('IP ', $log->details);
    }

    public function test_social_search_timeout_returns_clean_warning_and_never_creates_sandbox_leads(): void
    {
        \App\Models\PlatformSetting::current()->update([
            'google_places_api_key' => null,
            'gemini_api_key' => 'fake-engine-social-timeout',
        ]);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'timeout'], 504),
        ]);

        $res = app(\App\Services\LeadDiscoveryService::class)
            ->discoverForTenant($social, 'wig vendor', 'Lagos, Nigeria', 10, 'social');

        $this->assertEquals('social_search', $res['engine']);
        $this->assertEquals('Instagram & TikTok', $res['engine_label']);
        $this->assertEquals(0, $res['created']);
        $this->assertNotEmpty($res['warning'] ?? null);
        $this->assertStringContainsString('Instagram & TikTok', $res['warning']);
        $this->assertEquals(0, Lead::where('tenant_id', $social->id)->where('source', 'social_search')->count());
    }

    public function test_prefetch_websites_batch_includes_social_bio_links_and_fast_batch_skips_extra_fetches(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Zara Luxe',
            'business_name' => 'Zara Luxe Closet',
            'phone' => '+2348035550888',
            'social_handle' => '@zaraluxecloset',
            'website_url' => 'https://instagram.com/zaraluxecloset',
            'source' => 'social_search',
            'stage' => 'discovered',
            'metadata' => [
                'social_platform' => 'Instagram',
                'bio_link' => 'https://zaraluxe.bumpa.shop',
                'bio_summary' => 'Luxury dresses in Lekki.',
            ],
        ]);

        $bumpaHtml = '<html><head><title>Zara Luxe</title><meta name="description" content="Luxury dresses &amp; ready-to-wear fashion in Lekki, Lagos with fast nationwide delivery."><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><div class="product-card"><img src="/img/silk-dress.jpg" alt="Silk Midi Dress"><h3>Silk Midi Dress</h3><span>₦48,000</span><button>Buy Now</button></div><p>Shop authentic womenswear directly from Zara Luxe Closet.</p></body></html>';

        Http::fake([
            'https://zaraluxe.bumpa.shop*' => Http::response($bumpaHtml, 200),
            'https://instagram.com/*' => Http::response('should not fetch', 500),
        ]);

        $analyzer = app(ProspectAnalyzerService::class);
        $prefetched = $analyzer->prefetchWebsitesBatch([$lead]);

        $this->assertArrayHasKey($lead->id, $prefetched);
        $this->assertStringContainsString('Silk Midi Dress', (string) $prefetched[$lead->id]['html']);

        $asset = $analyzer->buildAssetForLead($social, $lead, null, $prefetched[$lead->id], false, null, true);
        $this->assertEquals('store_preview', $asset->variant);
        $this->assertEquals('Silk Midi Dress', $asset->findings['products'][0]['title']);
        Http::assertSentCount(1);
    }

    public function test_branded_slugs_collision_handling_and_curiosity_first_sms_copy(): void
    {
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $analyzer = app(ProspectAnalyzerService::class);

        $lead1 = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Jaytees',
            'business_name' => 'Jaytees Women Clothes | Shoes | Abuja | Nigeria',
            'phone' => '+2348035550701',
            'website_url' => 'https://jayteesclothing.com',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);
        $lead2 = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Jaytees Branch 2',
            'business_name' => 'Jaytees Women Clothes | Lagos',
            'phone' => '+2348035550702',
            'website_url' => 'https://jaytees2.ng',
            'source' => 'google_places',
            'stage' => 'discovered',
        ]);

        $slug1 = $analyzer->generateBrandedSlug($lead1);
        $this->assertEquals('jaytees-women-clothes', $slug1);

        $asset1 = ProspectAsset::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead1->id,
            'token' => 'oldtok11',
            'slug' => $slug1,
            'variant' => 'tech_audit',
            'source_url' => 'https://jayteesclothing.com',
            'source_platform' => 'Website',
            'audit_score' => 38,
            'findings' => [
                'platform' => 'Website',
                'domain' => 'jayteesclothing.com',
                'has_products' => false,
                'products' => [],
                'gaps' => [
                    ['title' => 'Missing HTTPS', 'severity' => 'high', 'detail' => 'No SSL.', 'q4i_fix' => 'Auto SSL.'],
                    ['title' => 'No Checkout', 'severity' => 'high', 'detail' => 'No checkout.', 'q4i_fix' => 'Escrow.'],
                ],
            ],
        ]);

        $slug2 = $analyzer->generateBrandedSlug($lead2);
        $this->assertEquals('jaytees-women-clothes-2', $slug2);

        // Both branded slug and legacy random token resolve cleanly
        $this->get('/a/jaytees-women-clothes')->assertOk();
        $this->get('/a/oldtok11')->assertOk();

        // Track B curiosity-first SMS includes exact audit score & branded URL
        $auditSms = $analyzer->buildOutreachCopy($social, $lead1, $asset1)['sms'];
        $this->assertLessThanOrEqual(155, strlen($auditSms));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $auditSms));
        $this->assertStringContainsString('38/100', $auditSms);
        $this->assertStringContainsString('/a/jaytees-women-clothes', $auditSms);

        // Track A curiosity-first SMS drops (N0/mo, 1.5% fee) ad jargon and highlights worldwide checkout
        $previewAsset = ProspectAsset::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead2->id,
            'token' => 'oldtok22',
            'slug' => $slug2,
            'variant' => 'store_preview',
            'source_platform' => 'Instagram',
            'audit_score' => 82,
            'findings' => [
                'platform' => 'Instagram',
                'domain' => 'jaytees2.ng',
                'has_products' => true,
                'products' => [['title' => 'Silk Dress', 'price' => '₦45,000', 'image' => null]],
                'gaps' => [],
            ],
        ]);
        $previewSms = $analyzer->buildOutreachCopy($social, $lead2, $previewAsset)['sms'];
        $this->assertLessThanOrEqual(155, strlen($previewSms));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $previewSms));
        $this->assertStringContainsStringIgnoringCase('worldwide', $previewSms);
        $this->assertStringNotContainsString('1.5%', $previewSms);
        $this->assertStringContainsString('/p/jaytees-women-clothes-2', $previewSms);
    }

    public function test_apify_instagram_and_tiktok_photo_importer_caches_locally_and_settings_saves_token(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();

        // Global settings saves encrypted apify_api_token
        $this->actingAs($admin)->post('/app/settings/global', [
            'ai_model_fast' => 'gemini-3.6-flash',
            'ai_model_reasoning' => 'gemini-3.6-flash',
            'apify_api_token' => 'apify_api_test_secret_123',
        ])->assertRedirect('/app/settings?scope=global');

        $this->assertEquals('apify_api_test_secret_123', \App\Models\PlatformSetting::current()->fresh()->apify_api_token);
        auth()->logout();

        $fakeJpg = "\xFF\xD8\xFF\xE0" . str_repeat('A', 64);

        Http::fake([
            'https://api.apify.com/v2/acts/apify~instagram-profile-scraper/*' => Http::response([
                [
                    'biography' => 'Luxury wigs & closures in Lekki. Nationwide & UK delivery.',
                    'profilePicUrlHD' => 'https://scontent.example.com/ig-avatar.jpg',
                    'latestPosts' => [
                        [
                            'displayUrl' => 'https://scontent.example.com/ig-post-1.jpg',
                            'caption' => 'Bone Straight 24 Inch Wig N35k #lagoswigs @lekki',
                        ],
                        [
                            'displayUrl' => 'https://scontent.example.com/ig-post-2.jpg',
                            'caption' => 'HD Frontal Closure ₦45,000 DM to order',
                        ],
                    ],
                ],
            ], 200),
            'https://api.apify.com/v2/acts/clockworks~free-tiktok-scraper/*' => Http::response([
                [
                    'authorMeta' => [
                        'avatar' => 'https://p16.tiktokcdn.example.com/tt-avatar.jpg',
                        'signature' => 'Fresh sneaker drops in Abuja.',
                    ],
                    'videoMeta' => ['coverUrl' => 'https://p16.tiktokcdn.example.com/tt-cover-1.jpg'],
                    'text' => 'Air Jordan 4 Retro NGN 65,000 #abujakicks',
                ],
            ], 200),
            'https://scontent.example.com/*' => Http::response($fakeJpg, 200, ['Content-Type' => 'image/jpeg']),
            'https://p16.tiktokcdn.example.com/*' => Http::response($fakeJpg, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $analyzer = app(ProspectAnalyzerService::class);

        // Instagram import -> parses N35k -> ₦35,000, caches locally, serves via /media/preview/{folder}/{file}
        $igLead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Amaka Wigs',
            'business_name' => 'Amaka Wigs Studio',
            'phone' => '+2348035550601',
            'social_handle' => '@amakawigsstudio',
            'website_url' => 'https://instagram.com/amakawigsstudio',
            'source' => 'social_search',
            'stage' => 'discovered',
            'metadata' => ['social_platform' => 'Instagram'],
        ]);

        $igAsset = $analyzer->buildAssetForLead($social, $igLead, null, null, false, null, false, true);
        $this->assertEquals('store_preview', $igAsset->variant);
        $this->assertEquals('amaka-wigs-studio', $igAsset->slug);
        $this->assertCount(2, $igAsset->findings['products']);
        $this->assertEquals('₦35,000', $igAsset->findings['products'][0]['price']);
        $this->assertStringContainsString('/media/preview/amaka-wigs-studio/item_1.jpg', $igAsset->findings['products'][0]['image']);
        $this->assertStringContainsString('/media/preview/amaka-wigs-studio/logo.jpg', (string) $igAsset->findings['store_logo']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('previews/amaka-wigs-studio/item_1.jpg');

        $this->get('/media/preview/amaka-wigs-studio/item_1.jpg')->assertOk();
        $this->get('/p/amaka-wigs-studio')
            ->assertOk()
            ->assertSee('Bone Straight 24 Inch Wig')
            ->assertSee('₦35,000')
            ->assertSee('/media/preview/amaka-wigs-studio/item_1.jpg', false);

        // TikTok import -> parses NGN 65,000 -> ₦65,000 & caches cover locally
        $ttLead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Abuja Kicks',
            'business_name' => 'Abuja Kicks Plug',
            'phone' => '+2348035550602',
            'social_handle' => '@abujakicksplug',
            'website_url' => 'https://tiktok.com/@abujakicksplug',
            'source' => 'social_search',
            'stage' => 'discovered',
            'metadata' => ['social_platform' => 'TikTok'],
        ]);

        $ttAsset = $analyzer->buildAssetForLead($social, $ttLead, null, null, false, null, false, true);
        $this->assertEquals('store_preview', $ttAsset->variant);
        $this->assertCount(1, $ttAsset->findings['products']);
        $this->assertEquals('₦65,000', $ttAsset->findings['products'][0]['price']);
        $this->assertStringContainsString('/media/preview/abuja-kicks-plug/item_1.jpg', $ttAsset->findings['products'][0]['image']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('previews/abuja-kicks-plug/item_1.jpg');
    }

    public function test_apify_filters_out_holiday_and_dispatch_announcement_posts_so_real_products_lead(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        \App\Models\PlatformSetting::current()->update(['apify_api_token' => 'apify_api_filter_test']);

        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        $fakeJpg = "\xFF\xD8\xFF\xE0" . str_repeat('B', 64);

        Http::fake([
            'https://api.apify.com/v2/acts/apify~instagram-profile-scraper/*' => Http::response([
                [
                    'biography' => 'Lagos wig brand specializing in 100% premium HD lace wigs.',
                    'profilePicUrlHD' => 'https://scontent.example.com/hc-logo.jpg',
                    'latestPosts' => [
                        ['displayUrl' => 'https://scontent.example.com/notice-1.jpg', 'caption' => 'We are counting down! We will be CLOSED from Tues 29th Dec to Wed 13th Jan 2027.'],
                        ['displayUrl' => 'https://scontent.example.com/notice-2.jpg', 'caption' => 'HURRY UP! IG/WhatsApp Orders deadline Tuesday 29th Dec by 5PM.'],
                        ['displayUrl' => 'https://scontent.example.com/notice-3.jpg', 'caption' => 'All Orders placed today will be DISPATCHED on 30th Wednesday Morning.'],
                        ['displayUrl' => 'https://scontent.example.com/wig-1.jpg', 'caption' => 'NEW ARRIVAL: 6x5 HD Lace Unit Wig ₦85,000 #lagoswigs'],
                        ['displayUrl' => 'https://scontent.example.com/wig-2.jpg', 'caption' => 'Silky Bone Straight Bob Wig N55k DM to order'],
                    ],
                ],
            ], 200),
            'https://scontent.example.com/*' => Http::response($fakeJpg, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'The Hair Caterers',
            'business_name' => 'The Hair Caterers',
            'social_handle' => '@thehaircaterers',
            'website_url' => 'https://instagram.com/thehaircaterers',
            'source' => 'social_search',
            'stage' => 'discovered',
            'metadata' => ['social_platform' => 'Instagram'],
        ]);

        $asset = app(ProspectAnalyzerService::class)->buildAssetForLead($social, $lead, null, null, false, null, false, true);
        $products = $asset->findings['products'] ?? [];

        $this->assertCount(2, $products);
        $titles = implode(' ', array_column($products, 'title'));
        $this->assertStringContainsString('Lace Unit Wig', $titles);
        $this->assertStringContainsString('Bone Straight Bob Wig', $titles);
        $this->assertStringNotContainsStringIgnoringCase('closed', $titles);
        $this->assertStringNotContainsStringIgnoringCase('deadline', $titles);
        $this->assertStringNotContainsStringIgnoringCase('dispatched', $titles);
    }

    public function test_auto_study_website_url_fills_product_brain_and_new_workspace_provisioning(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        \App\Models\PlatformSetting::current()->update(['gemini_api_key' => null]);

        $hostingHtml = <<<HTML
        <html>
          <head>
            <title>Q4I Hosting — Fast NVMe Cloud &amp; cPanel Hosting Nigeria</title>
            <meta name="description" content="Deploy Laravel, WordPress, and business email on blazing-fast NVMe servers with free SSL and 24/7 Lagos support.">
          </head>
          <body>
            <h1>Launch Your Site in 60 Seconds</h1>
            <h2>Plans starting at ₦5,500/mo with free .com.ng domain</h2>
            <p>Trusted by Nigerian startups, agencies, and e-commerce founders.</p>
          </body>
        </html>
        HTML;

        Http::fake([
            'https://host.q4iltd.com*' => Http::response($hostingHtml, 200),
        ]);

        // 1. Existing workspace auto-study button on /app/brain
        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);
        $this->actingAs($admin)
            ->post('/app/brain/auto-study', ['url' => 'https://host.q4iltd.com'])
            ->assertRedirect('/app/brain');

        $freshBrain = $social->fresh()->product_brain;
        $this->assertStringContainsString('NVMe servers', $freshBrain['positioning']);
        $this->assertStringContainsString('5,500', $freshBrain['pricing']);
        $this->assertNotEmpty($social->fresh()->discovery_queries);

        // 2. Provisioning a new workspace with auto_study=1 populates its brain automatically
        $this->actingAs($admin)
            ->post('/app/tenants', [
                'name' => 'Q4I Hosting',
                'slug' => 'q4i-hosting',
                'product_url' => 'https://host.q4iltd.com',
                'monthly_price_ngn' => 75000,
                'auto_study' => '1',
            ])
            ->assertRedirect('/app/brain');

        $newTenant = Tenant::where('slug', 'q4i-hosting')->firstOrFail();
        $this->assertStringContainsString('NVMe servers', $newTenant->product_brain['positioning']);
        $this->assertStringContainsString('5,500', $newTenant->product_brain['pricing']);

        // Brain page renders the 1-click Auto-Study card
        $this->actingAs($admin)->get('/app/brain')
            ->assertOk()
            ->assertSee('Auto-Study Website URL')
            ->assertSee('Auto-Study &amp; Fill Brain', false);
    }

    public function test_two_way_email_reply_closer_strips_quotes_skips_bounces_handles_stop_and_replies_from_inbox(): void
    {
        $admin = User::where('email', 'admin@q4iltd.com')->firstOrFail();
        $social = Tenant::where('slug', 'social-commerce')->firstOrFail();
        \App\Models\PlatformSetting::current()->update(['gemini_api_key' => null]);

        // Global Settings saves encrypted IMAP config
        $this->actingAs($admin)->post('/app/settings/global', [
            'ai_model_fast' => 'gemini-3.6-flash',
            'ai_model_reasoning' => 'gemini-3.6-flash',
            'imap_host' => 'mail.q4iltd.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'imap_username' => 'hello@q4iltd.com',
            'imap_password' => 'imap_secret_pass_123',
            'email_auto_reply_enabled' => '1',
        ])->assertRedirect('/app/settings?scope=global');

        $global = \App\Models\PlatformSetting::current()->fresh();
        $this->assertEquals('mail.q4iltd.com', $global->imap_host);
        $this->assertEquals('imap_secret_pass_123', $global->imap_password);
        $this->assertTrue($global->email_auto_reply_enabled);

        $poller = app(\App\Services\EmailReplyPollerService::class);

        // Quoted text & signatures stripped cleanly
        $rawEmail = "How much is the monthly fee?\n\nOn Tue, Dec 29, 2026 at 10:00 AM Q4I Growth <hello@q4iltd.com> wrote:\n> Old pitch text\n> More quoted lines";
        $this->assertEquals('How much is the monthly fee?', $poller->stripQuotedReply($rawEmail));

        // Bounces & self emails ignored
        $this->assertEquals('ignored', $poller->processInboundEmail([
            'from_email' => 'mailer-daemon@q4iltd.com',
            'subject' => 'Mail Delivery Failed',
            'body' => 'Undeliverable',
        ])['status']);
        $this->assertEquals('ignored', $poller->processInboundEmail([
            'from_email' => 'hello@q4iltd.com',
            'subject' => 'Re: Test',
            'body' => 'Self echo',
        ])['status']);

        $lead = Lead::create([
            'tenant_id' => $social->id,
            'name' => 'Bisi Ade',
            'business_name' => 'Bisi Luxury Bags',
            'email' => 'bisi@bisibags.ng',
            'source' => 'google_places',
            'stage' => 'conversing',
            'last_contacted_at' => now()->subHour(),
        ]);

        \App\Models\FollowupSequence::create([
            'tenant_id' => $social->id,
            'lead_id' => $lead->id,
            'step_number' => 1,
            'channel' => 'email',
            'scheduled_at' => now()->addHour(),
            'status' => 'pending',
        ]);

        // Matching reply cancels pending follow-ups, logs email thread, and sends AI reply (simulated in tests)
        $res = $poller->processInboundEmail([
            'from_email' => 'bisi@bisibags.ng',
            'from_name' => 'Bisi Ade',
            'subject' => 'Re: Built a free Q4I Escrow store preview',
            'body' => $rawEmail,
            'message_id' => '<msg-001@bisibags.ng>',
        ], true);

        $this->assertEquals('replied', $res['status']);
        $this->assertEquals(
            'cancelled',
            \App\Models\FollowupSequence::where('lead_id', $lead->id)->firstOrFail()->status
        );

        $conv = \App\Models\Conversation::where('lead_id', $lead->id)->where('channel', 'email')->firstOrFail();
        $this->assertEquals(2, $conv->messages()->count());

        // Duplicate Message-ID is safely skipped
        $dup = $poller->processInboundEmail([
            'from_email' => 'bisi@bisibags.ng',
            'subject' => 'Re: Built a free Q4I Escrow store preview',
            'body' => $rawEmail,
            'message_id' => '<msg-001@bisibags.ng>',
        ], true);
        $this->assertEquals('duplicate_message_id', $dup['reason']);

        // Human rep can reply manually from /app/inbox on the email thread
        $this->actingAs($admin)->post('/app/tenant/switch', ['tenant_id' => $social->id]);
        $this->actingAs($admin)->get('/app/inbox?conversation=' . $conv->id)
            ->assertOk()
            ->assertSee('Poll Email Replies')
            ->assertSee('bisi@bisibags.ng');

        $this->actingAs($admin)
            ->post("/app/inbox/{$conv->id}/reply", ['body' => 'Happy to walk you through it today!'])
            ->assertRedirect();
        $this->assertEquals('human_takeover', $conv->fresh()->status);

        // STOP opt-out over email marks lead opted out cleanly
        $stopRes = $poller->processInboundEmail([
            'from_email' => 'bisi@bisibags.ng',
            'subject' => 'Re: Unsubscribe',
            'body' => 'STOP',
            'message_id' => '<msg-002@bisibags.ng>',
        ], true);
        $this->assertEquals('matched_paused', $stopRes['status']);
        $this->assertTrue($lead->fresh()->opted_out);
    }
}
