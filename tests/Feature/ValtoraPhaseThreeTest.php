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

        // 1-page GSM-7 SMS copy includes preview link
        $copy = $analyzer->buildOutreachCopy($social, $lead, $asset);
        $this->assertLessThanOrEqual(155, strlen($copy['sms']));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $copy['sms']));
        $this->assertStringContainsString('/p/' . $asset->token, $copy['sms']);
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
            ->assertDontSee('Gemini', false)
            ->assertDontSee('Valtora', false);

        $this->assertEquals(1, $asset->fresh()->views_count);

        $copy = $analyzer->buildOutreachCopy($social, $lead, $asset);
        $this->assertLessThanOrEqual(155, strlen($copy['sms']));
        $this->assertSame(1, preg_match('/^[\x20-\x7E]+$/', $copy['sms']));
        $this->assertStringContainsString('/a/' . $asset->token, $copy['sms']);
        $this->assertStringContainsString('/a/' . $asset->token, $copy['email_body']);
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
}
