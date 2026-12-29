<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\ProspectAsset;
use App\Models\Tenant;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ProspectAnalyzerService
{
    private const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private const MAX_HTML_BYTES = 350000;

    public function __construct(
        protected Q4iSenderService $sender,
        protected GeminiAgentService $gemini
    ) {
    }

    /**
     * Detect login-walled social network profile URLs so raw HTTP scraping is skipped cleanly.
     * (Public bio-link tools like linktr.ee, bumpa.shop, selar.co are NOT blocked here and scan freely!)
     */
    public function isSocialNetworkUrl(?string $url): bool
    {
        if (!filled($url)) {
            return false;
        }

        $host = strtolower((string) (parse_url(trim((string) $url), PHP_URL_HOST) ?? ''));
        $host = preg_replace('/^www\.|^m\./', '', $host) ?? $host;

        return in_array($host, ['instagram.com', 'tiktok.com', 'facebook.com', 'fb.com', 'x.com', 'twitter.com'], true)
            || str_ends_with($host, '.instagram.com')
            || str_ends_with($host, '.tiktok.com')
            || str_ends_with($host, '.facebook.com');
    }

    /**
     * SSRF-safe public URL validator.
     * Blocks localhost, private/reserved IPv4 & IPv6 literals, and internal hostnames.
     */
    public function isSafePublicUrl(?string $url): bool
    {
        if (!filled($url)) {
            return false;
        }

        $parsed = parse_url(trim((string) $url));
        if (!is_array($parsed)) {
            return false;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower(trim((string) ($parsed['host'] ?? '')));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        // Direct IP literal check
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        // Skip live DNS lookup inside PHPUnit so Http::fake() domains work offline
        if (app()->runningUnitTests()) {
            return str_contains($host, '.');
        }

        $resolved = @gethostbyname($host);
        if ($resolved === $host || !filter_var($resolved, FILTER_VALIDATE_IP)) {
            return false;
        }

        return filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * Concurrently prefetch safe public websites AND non-social bio-links for a batch of leads (strict 4s timeout each).
     *
     * @param  array<int, Lead>  $leads
     * @return array<int, array{html: ?string, status: ?int, load_ms: ?int, effective_url: ?string, error: ?string}>
     */
    public function prefetchWebsitesBatch(array $leads): array
    {
        $targets = [];
        foreach ($leads as $lead) {
            $candidate = null;
            if ($this->isSafePublicUrl($lead->website_url) && !$this->isSocialNetworkUrl($lead->website_url)) {
                $candidate = trim((string) $lead->website_url);
            } else {
                $bioLink = trim((string) ($lead->metadata['bio_link'] ?? ''));
                if ($bioLink !== '' && $this->isSafePublicUrl($bioLink) && !$this->isSocialNetworkUrl($bioLink)) {
                    $candidate = $bioLink;
                }
            }

            if ($candidate !== null) {
                $targets[$lead->id] = $candidate;
            }
        }

        if (empty($targets)) {
            return [];
        }

        $out = [];
        $start = microtime(true);

        try {
            $responses = Http::pool(function (Pool $pool) use ($targets) {
                foreach ($targets as $leadId => $url) {
                    $pool->as((string) $leadId)
                        ->timeout(4)
                        ->connectTimeout(2)
                        ->withHeaders([
                            'User-Agent' => self::BROWSER_UA,
                            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                            'Accept-Language' => 'en-US,en;q=0.9',
                        ])
                        ->get($url);
                }
            });

            $elapsedMs = (int) round((microtime(true) - $start) * 1000);
            foreach ($targets as $leadId => $url) {
                $res = $responses[(string) $leadId] ?? null;
                if ($res instanceof Response) {
                    $out[$leadId] = [
                        'html' => substr($res->body(), 0, self::MAX_HTML_BYTES),
                        'status' => $res->status(),
                        'load_ms' => $elapsedMs,
                        'effective_url' => (string) ($res->effectiveUri() ?: $url),
                        'error' => null,
                    ];
                } else {
                    $out[$leadId] = [
                        'html' => null,
                        'status' => null,
                        'load_ms' => $elapsedMs,
                        'effective_url' => $url,
                        'error' => $res instanceof Throwable ? $res->getMessage() : 'unreachable',
                    ];
                }
            }
        } catch (Throwable $e) {
            foreach ($targets as $leadId => $url) {
                $out[$leadId] = ['html' => null, 'status' => null, 'load_ms' => null, 'effective_url' => $url, 'error' => $e->getMessage()];
            }
        }

        return $out;
    }

    /**
     * Fetch a single lead's website safely.
     *
     * @return array{html: ?string, status: ?int, load_ms: ?int, effective_url: ?string, error: ?string}
     */
    protected function fetchSingleWebsite(string $url, int $timeout = 7): array
    {
        if (!$this->isSafePublicUrl($url)) {
            return ['html' => null, 'status' => null, 'load_ms' => null, 'effective_url' => null, 'error' => 'unsafe_or_missing_url'];
        }

        $start = microtime(true);
        try {
            $res = Http::timeout($timeout)
                ->connectTimeout(4)
                ->withHeaders([
                    'User-Agent' => self::BROWSER_UA,
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                ->get($url);

            return [
                'html' => substr($res->body(), 0, self::MAX_HTML_BYTES),
                'status' => $res->status(),
                'load_ms' => (int) round((microtime(true) - $start) * 1000),
                'effective_url' => (string) ($res->effectiveUri() ?: $url),
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'html' => null,
                'status' => null,
                'load_ms' => (int) round((microtime(true) - $start) * 1000),
                'effective_url' => $url,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Analyze HTML for platform signals, products, and real conversion/technical gaps.
     */
    public function inspectHtml(?string $html, ?string $url = null, ?int $statusCode = null, ?int $loadMs = null): array
    {
        $domain = $url ? (parse_url($url, PHP_URL_HOST) ?: $url) : null;
        $raw = (string) ($html ?? '');
        $lower = strtolower($raw);

        // 1) Platform detection
        $platform = 'Website';
        if ($domain && str_contains($domain, 'instagram.com')) {
            $platform = 'Instagram';
        } elseif ($domain && str_contains($domain, 'tiktok.com')) {
            $platform = 'TikTok';
        } elseif ($domain && str_contains($domain, 'facebook.com')) {
            $platform = 'Facebook';
        } elseif ($domain && str_contains($domain, 'linktr.ee')) {
            $platform = 'Linktree';
        } elseif ($domain && str_contains($domain, 'beacons.ai')) {
            $platform = 'Beacons';
        } elseif ($domain && str_contains($domain, 'selar.co')) {
            $platform = 'Selar';
        } elseif ($domain && str_contains($domain, 'bumpa.shop')) {
            $platform = 'Bumpa';
        } elseif ($domain && str_contains($domain, 'paystack.shop')) {
            $platform = 'Paystack Store';
        } elseif ($domain && str_contains($domain, 'flutterwave.com')) {
            $platform = 'Flutterwave Store';
        } elseif (
            str_contains($lower, 'cdn.shopify.com')
            || str_contains($lower, 'shopify.theme')
            || str_contains($lower, 'shopify.shop')
            || str_contains($lower, 'myshopify.com')
            || str_contains($lower, 'shopify-section')
            || str_contains($lower, '/cdn/shop/')
        ) {
            $platform = 'Shopify';
        } elseif (str_contains($lower, 'woocommerce') || str_contains($lower, 'wp-content/plugins/woocommerce')) {
            $platform = 'WooCommerce';
        } elseif (str_contains($lower, 'wp-content')) {
            $platform = 'WordPress';
        } elseif (str_contains($lower, 'wixstatic.com')) {
            $platform = 'Wix';
        } elseif (str_contains($lower, 'flutterwave')) {
            $platform = 'Flutterwave';
        } elseif (str_contains($lower, 'paystack')) {
            $platform = 'Paystack';
        } elseif (!$url) {
            $platform = 'Instagram';
        }

        // 2) Store logo & description extraction
        $storeLogo = null;
        if (preg_match('/<img[^>]+(?:class|id|alt)=["\'][^"\']*logo[^"\']*["\'][^>]*src=["\']([^"\']+)["\']/i', $raw, $lgM)) {
            $storeLogo = $this->resolveUrl(html_entity_decode($lgM[1]), $url);
        } elseif (preg_match('/<img[^>]+src=["\']([^"\']+)["\'][^>]+(?:class|id|alt)=["\'][^"\']*logo[^"\']*["\']/i', $raw, $lgM2)) {
            $storeLogo = $this->resolveUrl(html_entity_decode($lgM2[1]), $url);
        } elseif (preg_match('/<link[^>]+rel=["\'](?:apple-touch-icon|shortcut icon|icon)["\'][^>]+href=["\']([^"\']+)["\']/i', $raw, $icM)) {
            $storeLogo = $this->resolveUrl(html_entity_decode($icM[1]), $url);
        }

        $storeDescription = null;
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/i', $raw, $descM)) {
            $storeDescription = Str::limit(trim(html_entity_decode($descM[1])), 160, '...');
        } elseif (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']+)["\']/i', $raw, $ogDescM)) {
            $storeDescription = Str::limit(trim(html_entity_decode($ogDescM[1])), 160, '...');
        }

        // 3) Product detection & multi-strategy extraction (JSON-LD -> DOM images -> OpenGraph)
        $products = [];
        $hasSchemaProduct = str_contains($lower, '"@type":"product"') || str_contains($lower, '"@type": "product"');
        $hasPrice = preg_match('/(?:₦|ngn|ghs|\$|£)\s?\d[\d,\.]*/iu', $raw) === 1;
        $hasCart = str_contains($lower, 'add to cart') || str_contains($lower, 'buy now') || str_contains($lower, 'add-to-cart');
        $hasProducts = $hasSchemaProduct || ($hasPrice && $hasCart) || ($hasPrice && strlen($raw) > 500 && str_contains($lower, 'shop'));

        // Strategy A: JSON-LD Product schema
        if (preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $raw, $ldMatches)) {
            foreach ($ldMatches[1] as $jsonBlob) {
                $decoded = json_decode(trim($jsonBlob), true);
                if (!is_array($decoded)) {
                    continue;
                }
                $nodes = isset($decoded['@graph']) && is_array($decoded['@graph']) ? $decoded['@graph'] : [$decoded];
                foreach ($nodes as $node) {
                    if (!is_array($node) || ($node['@type'] ?? '') !== 'Product') {
                        continue;
                    }
                    $title = trim((string) ($node['name'] ?? ''));
                    if ($title === '') {
                        continue;
                    }
                    $img = $node['image'] ?? null;
                    if (is_array($img)) {
                        $img = $img[0] ?? null;
                    }
                    $offerPrice = $node['offers']['price'] ?? null;
                    $offerCurr = $node['offers']['priceCurrency'] ?? 'NGN';
                    $products[] = [
                        'title' => mb_substr($title, 0, 64),
                        'price' => $offerPrice !== null ? ($offerCurr . ' ' . number_format((float) $offerPrice, 0)) : 'Escrow Ready',
                        'image' => is_string($img) ? $this->resolveUrl($img, $url) : null,
                    ];
                    if (count($products) >= 6) {
                        break 2;
                    }
                }
            }
        }

        // Strategy B: Real DOM product card photo scraper (captures product grids on any store!)
        if (count($products) < 6 && strlen($raw) > 300) {
            $domProducts = $this->extractProductsFromDom($raw, $url, $storeLogo);
            $seenImages = array_filter(array_column($products, 'image'));
            $seenTitles = array_map('strtolower', array_column($products, 'title'));
            foreach ($domProducts as $dp) {
                if (count($products) >= 6) {
                    break;
                }
                if ($dp['image'] && in_array($dp['image'], $seenImages, true)) {
                    continue;
                }
                if (in_array(strtolower($dp['title']), $seenTitles, true)) {
                    continue;
                }
                $products[] = $dp;
                if ($dp['image']) {
                    $seenImages[] = $dp['image'];
                }
                $seenTitles[] = strtolower($dp['title']);
                $hasProducts = true;
            }
        }

        // Strategy C: OpenGraph fallback card (skip store logos & generic homepage titles!)
        if (empty($products) && $hasProducts) {
            preg_match('/property=["\']og:title["\'][^>]*content=["\']([^"\']+)["\']/i', $raw, $ogT);
            preg_match('/property=["\']og:image["\'][^>]*content=["\']([^"\']+)["\']/i', $raw, $ogI);
            preg_match('/(?:₦|NGN|GHS|\$|£)\s?\d[\d,\.]*/iu', $raw, $prM);
            $ogImgResolved = isset($ogI[1]) ? $this->resolveUrl(html_entity_decode($ogI[1]), $url) : null;
            if (!$storeLogo && $ogImgResolved) {
                $storeLogo = $ogImgResolved;
            }

            $ogTitle = html_entity_decode(trim($ogT[1] ?? ''));
            $ogTitleLower = strtolower($ogTitle);
            $isLogoImage = $ogImgResolved && (
                str_contains(strtolower($ogImgResolved), 'logo')
                || $this->sameAssetUrl($ogImgResolved, $storeLogo)
            );
            $isGenericHomepage = $ogTitle === ''
                || str_contains($ogTitleLower, 'online clothing store')
                || str_contains($ogTitleLower, 'online store')
                || str_contains($ogTitleLower, 'official website')
                || str_starts_with($ogTitleLower, 'home -');

            if (!$isLogoImage && !$isGenericHomepage) {
                $products[] = [
                    'title' => mb_substr($ogTitle, 0, 64),
                    'price' => isset($prM[0]) ? trim($prM[0]) : 'Escrow Ready',
                    'image' => $ogImgResolved,
                ];
            }
        }

        // 3) Real Conversion & Technical Audit scoring
        $score = 92;
        $gaps = [];

        if ($url && !str_starts_with(strtolower($url), 'https://')) {
            $score -= 14;
            $gaps[] = [
                'title' => 'Missing HTTPS Security',
                'severity' => 'high',
                'detail' => 'Browsers show a "Not Secure" warning to buyers before they enter payment details.',
                'q4i_fix' => 'Hosted on SSL-encrypted Q4I checkout & storefront links automatically.',
            ];
        }

        if ($url && ($statusCode === null || $statusCode >= 400)) {
            $score -= 18;
            $gaps[] = [
                'title' => $statusCode ? "Broken Page Response (HTTP {$statusCode})" : 'Unreachable / Slow Storefront',
                'severity' => 'high',
                'detail' => 'Buyers tapping your link risk hitting an error or timeout before seeing products.',
                'q4i_fix' => 'Always-on mobile storefront hosted on high-availability Q4I infrastructure.',
            ];
        }

        if ($loadMs !== null && $loadMs > 1800) {
            $score -= 8;
            $gaps[] = [
                'title' => 'Slow Mobile Response (' . number_format($loadMs / 1000, 1) . 's)',
                'severity' => 'medium',
                'detail' => 'Mobile buyers on 3G/4G networks abandon pages that take too long to paint.',
                'q4i_fix' => 'Lightweight checkout links engineered for instant mobile opening in Nigeria.',
            ];
        }

        $hasCheckout = $hasCart || str_contains($lower, 'checkout') || str_contains($lower, 'paystack') || str_contains($lower, 'flutterwave') || str_contains($lower, 'rexpay') || str_contains($lower, 'escrow');
        if (!$hasCheckout) {
            $score -= 18;
            $gaps[] = [
                'title' => 'No Automated Checkout / Escrow Flow',
                'severity' => 'high',
                'detail' => 'Buyers cannot pay securely in one tap, creating "DM for price" drop-off and fake alert exposure.',
                'q4i_fix' => 'Instant Escrow-protected checkout (Bank Transfer, Card & USSD) with 4-digit delivery PIN.',
            ];
        }

        $hasMetaDesc = preg_match('/<meta[^>]*name=["\']description["\'][^>]*>/i', $raw) === 1;
        if (!$hasMetaDesc && strlen($raw) > 200) {
            $score -= 8;
            $gaps[] = [
                'title' => 'Missing Meta Description & Social Preview',
                'severity' => 'medium',
                'detail' => 'When shared on WhatsApp or Google, links show blank snippets that reduce click-through rates.',
                'q4i_fix' => 'Rich WhatsApp, Google & AI-ready previews pre-configured out of the box.',
            ];
        }

        $hasViewport = preg_match('/<meta[^>]*name=["\']viewport["\'][^>]*>/i', $raw) === 1;
        if (!$hasViewport && strlen($raw) > 200) {
            $score -= 10;
            $gaps[] = [
                'title' => 'Missing Mobile Viewport Config',
                'severity' => 'high',
                'detail' => 'Desktop layouts force mobile shoppers to pinch-and-zoom, killing impulse purchases.',
                'q4i_fix' => 'Mobile-first responsive checkout optimized for WhatsApp in-app browsers.',
            ];
        }

        $hasWhatsapp = str_contains($lower, 'wa.me') || str_contains($lower, 'api.whatsapp.com');
        if (!$hasWhatsapp) {
            $score -= 8;
            $gaps[] = [
                'title' => 'No Direct WhatsApp Order CTA',
                'severity' => 'medium',
                'detail' => 'High-intent shoppers who prefer a quick question before paying have nowhere to tap.',
                'q4i_fix' => '1-tap WhatsApp Closer handoff built right into every product and checkout page.',
            ];
        }

        $hasSchema = str_contains($lower, 'application/ld+json');
        if (!$hasSchema && strlen($raw) > 200) {
            $score -= 6;
            $gaps[] = [
                'title' => 'Missing Structured Data (AI & Google Visibility)',
                'severity' => 'medium',
                'detail' => 'Search engines and AI assistants struggle to cite your brand, products, and pricing.',
                'q4i_fix' => 'Clean JSON-LD schema & fast shareable storefront pages built automatically.',
            ];
        }

        $deadLinks = preg_match_all('/href=["\'](?:#|\s*)["\']/i', $raw);
        if ($deadLinks >= 3) {
            $score -= 6;
            $gaps[] = [
                'title' => "Placeholder / Unlinked CTAs ({$deadLinks} found)",
                'severity' => 'medium',
                'detail' => 'Buttons pointing to "#" trap buyers and erode trust right before checkout.',
                'q4i_fix' => 'Every CTA leads directly into a live, verified payment or booking flow.',
            ];
        }

        // Guarantee at least 2 useful conversion observations even when HTML wasn't available (e.g. social-only)
        if (empty($gaps)) {
            $gaps[] = [
                'title' => 'No Automated Escrow Protection Detected',
                'severity' => 'high',
                'detail' => 'Manual transfer confirmation slows fulfillment and exposes sellers to fake alert scams.',
                'q4i_fix' => 'Q4I Escrow Vault verifies cleared funds before dispatch and releases 24h after PIN.',
            ];
            $gaps[] = [
                'title' => 'Opportunity: Faster Mobile Checkout Funnel',
                'severity' => 'medium',
                'detail' => 'Turning social clicks directly into a 1-page checkout reduces buyer drop-off significantly.',
                'q4i_fix' => 'Launch a dedicated free Q4I checkout page in 60 seconds.',
            ];
            $score = min($score, 68);
        }

        $score = max(38, min(92, $score));

        return [
            'platform' => $platform,
            'domain' => $domain,
            'store_logo' => $storeLogo,
            'store_description' => $storeDescription,
            'has_products' => $hasProducts,
            'products' => $products,
            'gaps' => array_slice($gaps, 0, 5),
            'audit_score' => $score,
            'http_status' => $statusCode,
            'load_ms' => $loadMs,
        ];
    }

    /**
     * Resolve relative, protocol-relative, Shopify {width}, or absolute image URLs cleanly.
     */
    public function resolveUrl(?string $src, ?string $baseUrl): ?string
    {
        $src = trim((string) $src);
        if ($src === '' || str_starts_with(strtolower($src), 'data:') || str_contains(strtolower($src), 'blank.gif')) {
            return null;
        }
        // Replace Shopify responsive lazy-image placeholders before URL validation
        $src = str_ireplace(['{width}', '%7bwidth%7d'], '600', $src);
        $src = preg_replace('/\s+/', '%20', $src) ?? $src;

        if (str_starts_with($src, '//')) {
            $src = 'https:' . $src;
        } elseif (!preg_match('#^https?://#i', $src)) {
            if (!filled($baseUrl)) {
                return null;
            }
            $parts = parse_url(trim((string) $baseUrl));
            $scheme = $parts['scheme'] ?? 'https';
            $host = $parts['host'] ?? '';
            if ($host === '') {
                return null;
            }
            $src = $scheme . '://' . $host . '/' . ltrim($src, '/');
        }
        if (preg_match('/\.svg(?:\?|$)/i', $src)) {
            return null;
        }

        return filter_var($src, FILTER_VALIDATE_URL) ? $src : null;
    }

    /**
     * Compare two URLs ignoring query string parameters (e.g. ?v=123).
     */
    protected function sameAssetUrl(?string $a, ?string $b): bool
    {
        if (!filled($a) || !filled($b)) {
            return false;
        }
        $strip = fn (string $u): string => strtolower((string) preg_replace('/\?.*$/', '', trim($u)));

        return $strip((string) $a) === $strip((string) $b);
    }

    /**
     * Pick a crisp mid/high-res URL from an HTML srcset string (last entry <= 1000w, else last overall).
     */
    protected function pickSrcsetUrl(string $srcset): ?string
    {
        $candidates = [];
        foreach (explode(',', $srcset) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $entry) ?: [];
            $url = $parts[0] ?? '';
            if ($url === '' || str_starts_with(strtolower($url), 'data:')) {
                continue;
            }
            $width = 0;
            if (isset($parts[1]) && preg_match('/^(\d+)w$/i', $parts[1], $wm)) {
                $width = (int) $wm[1];
            }
            $candidates[] = ['url' => $url, 'width' => $width];
        }

        if (empty($candidates)) {
            return null;
        }

        $best = null;
        foreach ($candidates as $c) {
            if ($c['width'] > 0 && $c['width'] <= 1000) {
                $best = $c['url'];
            }
        }

        return $best ?: $candidates[count($candidates) - 1]['url'];
    }

    /**
     * Detect currency symbol from store HTML (defaults to ₦ for Nigerian pilot stores).
     */
    protected function detectCurrencySymbol(string $html): string
    {
        if ($html === '') {
            return '₦';
        }
        if (str_contains($html, '₦') || preg_match('/\b(NGN|Nigeria|Lagos|Abuja|Port Harcourt)\b/i', $html)) {
            return '₦';
        }
        if (preg_match('/(GH₵|\bGHS\b|Accra|Ghana)/iu', $html)) {
            return 'GHS ';
        }
        if (preg_match('/(£|\bGBP\b)/iu', $html)) {
            return '£';
        }
        if (preg_match('/(\bUSD\b|US\$|\$\s?\d)/i', $html)) {
            return '$';
        }

        return '₦';
    }

    /**
     * Build candidate HTTPS origins (canonical host + www. fallback when absent).
     *
     * @return array<int, string>
     */
    protected function candidateOrigins(string $baseUrl): array
    {
        $host = strtolower((string) (parse_url(trim($baseUrl), PHP_URL_HOST) ?? ''));
        if ($host === '') {
            return [];
        }

        $origins = ['https://' . $host];
        if (!str_starts_with($host, 'www.')) {
            $origins[] = 'https://www.' . $host;
        } else {
            $origins[] = 'https://' . substr($host, 4);
        }

        return array_values(array_unique($origins));
    }

    /**
     * Pull up to 6 real products & high-res photos directly from a Shopify store's public JSON endpoints,
     * falling back to /collections/all HTML DOM scraping if /products.json is disabled.
     */
    protected function fetchShopifyProducts(string $baseUrl, ?string $currencySymbol = null, ?string $storeLogo = null, bool $fastBatch = false): array
    {
        $origins = $this->candidateOrigins($baseUrl);
        if (empty($origins)) {
            return [];
        }

        $sym = $currencySymbol ?: '₦';
        $targetOrigins = $fastBatch ? [$origins[0]] : $origins;
        $paths = $fastBatch ? ['/products.json?limit=6'] : ['/products.json?limit=6', '/collections/all/products.json?limit=6'];
        $timeout = $fastBatch ? 2.5 : 6;
        $connectTimeout = $fastBatch ? 2 : 4;

        foreach ($targetOrigins as $origin) {
            foreach ($paths as $path) {
                $endpoint = $origin . $path;
                if (!$this->isSafePublicUrl($endpoint)) {
                    continue;
                }

                try {
                    $res = Http::timeout($timeout)->connectTimeout($connectTimeout)
                        ->withHeaders([
                            'User-Agent' => self::BROWSER_UA,
                            'Accept' => 'application/json',
                        ])
                        ->get($endpoint);
                    if (!$res->successful()) {
                        continue;
                    }
                    $list = $res->json('products');
                    if (!is_array($list) || empty($list)) {
                        continue;
                    }

                    $withImage = [];
                    $withoutImage = [];
                    foreach ($list as $prod) {
                        if (!is_array($prod)) {
                            continue;
                        }
                        $title = trim((string) ($prod['title'] ?? ''));
                        if ($title === '') {
                            continue;
                        }
                        $rawImg = $prod['images'][0]['src'] ?? ($prod['image']['src'] ?? null);
                        $img = $this->resolveUrl(is_string($rawImg) ? $rawImg : null, $origin);
                        $rawPrice = $prod['variants'][0]['price'] ?? null;
                        $item = [
                            'title' => mb_substr($title, 0, 64),
                            'price' => is_numeric($rawPrice) ? ($sym . number_format((float) $rawPrice, 0)) : 'Escrow Ready',
                            'image' => $img,
                            'category' => trim((string) ($prod['product_type'] ?? '')) ?: null,
                        ];
                        if ($img) {
                            $withImage[] = $item;
                        } else {
                            $withoutImage[] = $item;
                        }
                    }

                    $out = array_slice(array_merge($withImage, $withoutImage), 0, 6);
                    if (!empty($out)) {
                        return $out;
                    }
                } catch (Throwable) {
                    continue;
                }
            }
        }

        if ($fastBatch) {
            return [];
        }

        // Fallback: scrape /collections/all HTML directly when Shopify JSON endpoints are disabled
        $colUrl = $origins[0] . '/collections/all';
        if ($this->isSafePublicUrl($colUrl)) {
            $colPage = $this->fetchSingleWebsite($colUrl, 7);
            if (!empty($colPage['html']) && ($colPage['status'] ?? 0) >= 200 && ($colPage['status'] ?? 0) < 400) {
                $domItems = $this->extractProductsFromDom($colPage['html'], $colPage['effective_url'] ?: $colUrl, $storeLogo);
                if (!empty($domItems)) {
                    return $domItems;
                }
            }
        }

        return [];
    }

    /**
     * Find a same-host catalog page URL (/shop, /store, /products, /collections/all) inside homepage HTML.
     */
    protected function discoverCatalogUrl(string $html, string $baseUrl): ?string
    {
        $baseHost = strtolower((string) (parse_url($baseUrl, PHP_URL_HOST) ?? ''));
        if ($baseHost === '') {
            return null;
        }
        $normalizedBaseHost = preg_replace('/^www\./', '', $baseHost) ?? $baseHost;

        if (!preg_match_all('/<a[^>]+href=["\']([^"\']*(?:\/collections\/all|\/collections\/[^"\']+?|\/shop|\/store|\/products)\/?[^"\']*)["\']/i', $html, $matches)) {
            return null;
        }

        foreach ($matches[1] as $href) {
            $resolved = $this->resolveUrl(html_entity_decode($href), $baseUrl);
            if (!$resolved || !$this->isSafePublicUrl($resolved)) {
                continue;
            }
            $host = preg_replace('/^www\./', '', strtolower((string) (parse_url($resolved, PHP_URL_HOST) ?? ''))) ?? '';
            if ($host !== $normalizedBaseHost) {
                continue;
            }
            if (preg_match('/\.(?:jpg|jpeg|png|webp|css|js|pdf)(?:\?|$)/i', $resolved)) {
                continue;
            }

            return $resolved;
        }

        return null;
    }

    /**
     * Pull up to 6 real products & photos directly from a WooCommerce store's public Store API.
     */
    protected function fetchWooProducts(string $baseUrl, bool $fastBatch = false): array
    {
        $parts = parse_url(trim($baseUrl));
        $host = $parts['host'] ?? '';
        if ($host === '') {
            return [];
        }
        $endpoint = 'https://' . $host . '/wp-json/wc/store/v1/products?per_page=6';
        if (!$this->isSafePublicUrl($endpoint)) {
            return [];
        }

        $timeout = $fastBatch ? 2.5 : 6;
        $connectTimeout = $fastBatch ? 2 : 4;

        try {
            $res = Http::timeout($timeout)->connectTimeout($connectTimeout)
                ->withHeaders([
                    'User-Agent' => self::BROWSER_UA,
                    'Accept' => 'application/json',
                ])
                ->get($endpoint);
            if (!$res->successful()) {
                return [];
            }
            $list = $res->json();
            if (!is_array($list)) {
                return [];
            }

            $out = [];
            foreach (array_slice($list, 0, 6) as $prod) {
                if (!is_array($prod)) {
                    continue;
                }
                $title = html_entity_decode(trim((string) ($prod['name'] ?? '')));
                $rawImg = $prod['images'][0]['src'] ?? null;
                $minorUnit = (int) ($prod['prices']['currency_minor_unit'] ?? 2);
                $rawPrice = $prod['prices']['price'] ?? null;
                $sym = (string) ($prod['prices']['currency_symbol'] ?? '₦');
                if ($title === '') {
                    continue;
                }
                $priceFormatted = is_numeric($rawPrice)
                    ? ($sym . number_format(((float) $rawPrice) / (10 ** $minorUnit), 0))
                    : 'Escrow Ready';
                $out[] = [
                    'title' => mb_substr($title, 0, 64),
                    'price' => $priceFormatted,
                    'image' => $this->resolveUrl(is_string($rawImg) ? $rawImg : null, $baseUrl),
                    'category' => trim((string) ($prod['categories'][0]['name'] ?? '')) ?: null,
                ];
            }

            return $out;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Extract real product images, titles & prices directly from page DOM while skipping logos/icons/badges.
     */
    protected function extractProductsFromDom(string $html, ?string $baseUrl, ?string $storeLogo = null): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded) {
            return [];
        }

        $skipWords = ['logo', 'icon', 'spinner', 'loader', 'avatar', 'flag', 'badge', 'payment', 'visa', 'mastercard', 'facebook', 'instagram', 'twitter', 'whatsapp', 'pixel', 'placeholder', 'arrow', 'emoji'];
        $results = [];
        $seenUrls = [];

        foreach ($dom->getElementsByTagName('img') as $img) {
            if (count($results) >= 6) {
                break;
            }
            $rawSrc = $img->getAttribute('data-src')
                ?: ($img->getAttribute('data-lazy-src')
                    ?: ($img->getAttribute('data-original') ?: $img->getAttribute('src')));

            if ((!$rawSrc || str_starts_with(strtolower(trim($rawSrc)), 'data:')) && $img->getAttribute('data-srcset')) {
                $rawSrc = $this->pickSrcsetUrl($img->getAttribute('data-srcset'));
            }
            if ((!$rawSrc || str_starts_with(strtolower(trim($rawSrc)), 'data:')) && $img->getAttribute('srcset')) {
                $rawSrc = $this->pickSrcsetUrl($img->getAttribute('srcset'));
            }
            if (!$rawSrc || str_starts_with(strtolower(trim($rawSrc)), 'data:')) {
                // libxml2's HTML4 parser treats HTML5 <source> as non-void, nesting <img> inside <source>
                $ancestor = $img->parentNode;
                for ($up = 0; $up < 2 && $ancestor instanceof \DOMElement; $up++) {
                    $tag = strtolower($ancestor->tagName);
                    if ($tag === 'source') {
                        $set = $ancestor->getAttribute('data-srcset') ?: $ancestor->getAttribute('srcset');
                        if ($set && ($picked = $this->pickSrcsetUrl($set))) {
                            $rawSrc = $picked;
                            break;
                        }
                    } elseif ($tag === 'picture') {
                        foreach ($ancestor->getElementsByTagName('source') as $source) {
                            $set = $source->getAttribute('data-srcset') ?: $source->getAttribute('srcset');
                            if ($set && ($picked = $this->pickSrcsetUrl($set))) {
                                $rawSrc = $picked;
                                break 2;
                            }
                        }
                    }
                    $ancestor = $ancestor->parentNode;
                }
            }

            $resolved = $this->resolveUrl($rawSrc, $baseUrl);
            if (!$resolved || isset($seenUrls[$resolved]) || $this->sameAssetUrl($resolved, $storeLogo)) {
                continue;
            }

            $metaStr = strtolower($resolved . ' ' . $img->getAttribute('alt') . ' ' . $img->getAttribute('class'));
            $skip = false;
            foreach ($skipWords as $sw) {
                if (str_contains($metaStr, $sw)) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }

            // Walk up up to 5 parent containers to detect product card container, title & price
            // (accommodates HTML5 <source> -> <picture> -> <a> -> .product-card nesting in libxml2,
            // and stops climbing once a product card container is checked so prices never bleed from siblings)
            $title = trim(html_entity_decode($img->getAttribute('alt')));
            $price = null;
            $inProductContainer = false;
            $node = $img->parentNode;
            for ($depth = 0; $depth < 5 && $node; $depth++) {
                $isContainer = false;
                if ($node instanceof \DOMElement) {
                    $tagName = strtolower($node->tagName);
                    if (in_array($tagName, ['body', 'html', 'main', 'section'], true)) {
                        break;
                    }
                    $cls = strtolower($node->getAttribute('class'));
                    if (str_contains($cls, 'product') || str_contains($cls, 'grid__item') || str_contains($cls, 'card')) {
                        $inProductContainer = true;
                        $isContainer = true;
                    }
                }
                $text = trim(preg_replace('/\s+/', ' ', (string) $node->textContent) ?? '');
                if (!$price && strlen($text) <= 520 && preg_match('/(?:₦|NGN|GHS|\$|£)\s?\d[\d,\.]*/iu', $text, $pm)) {
                    $price = trim($pm[0]);
                }
                if ($title === '' && $node instanceof \DOMElement) {
                    foreach (['h2', 'h3', 'h4', 'a'] as $tag) {
                        $found = $node->getElementsByTagName($tag);
                        foreach ($found as $el) {
                            $href = strtolower($tag === 'a' ? $el->getAttribute('href') : '');
                            if ($tag === 'a' && $href !== '' && !str_contains($href, '/product') && !str_contains($href, '/collections/') && $found->length > 1) {
                                continue;
                            }
                            $candText = trim(preg_replace('/\s+/', ' ', (string) $el->textContent) ?? '');
                            if (strlen($candText) >= 3 && strlen($candText) <= 70) {
                                $title = $candText;
                                break 2;
                            }
                        }
                    }
                }
                if ($isContainer) {
                    break;
                }
                $node = $node->parentNode;
            }

            // Ignore tiny explicit thumbnails/icons unless inside a known product card container
            $w = (int) $img->getAttribute('width');
            $h = (int) $img->getAttribute('height');
            if (!$inProductContainer && (($w > 0 && $w < 100) || ($h > 0 && $h < 100))) {
                continue;
            }

            // Require either a nearby price or a meaningful product alt/title to avoid random banners
            if ($price === null && strlen($title) < 4) {
                continue;
            }

            $seenUrls[$resolved] = true;
            $results[] = [
                'title' => mb_substr($title !== '' ? $title : 'Featured Product', 0, 64),
                'price' => $price ?: 'Escrow Ready',
                'image' => $resolved,
            ];
        }

        // Prioritize priced items over unpriced category tiles so real products surface first
        $priced = array_values(array_filter($results, fn ($item) => ($item['price'] ?? 'Escrow Ready') !== 'Escrow Ready'));
        $unpriced = array_values(array_filter($results, fn ($item) => ($item['price'] ?? 'Escrow Ready') === 'Escrow Ready'));

        if (count($priced) >= 2) {
            $filteredUnpriced = array_values(array_filter($unpriced, function ($item) {
                $t = trim((string) ($item['title'] ?? ''));
                $words = preg_split('/\s+/', $t) ?: [];
                $isAllCapsTile = count($words) <= 2 && $t !== '' && strtoupper($t) === $t && preg_match('/[A-Z]/', $t);

                return !$isAllCapsTile;
            }));

            return array_slice(array_merge($priced, count($priced) < 3 ? $filteredUnpriced : []), 0, 6);
        }

        return array_slice(array_merge($priced, $unpriced), 0, 6);
    }

    /**
     * Build a structured social-selling analysis for Instagram, TikTok & Facebook accounts
     * using pre-extracted search metadata, optional live Google Search lookup, and bio-link scanning.
     */
    public function buildSocialAnalysis(
        Tenant $tenant,
        Lead $lead,
        bool $allowLiveLookup = false,
        ?array $prefetchedBio = null,
        bool $allowBioFetch = true
    ): array {
        $meta = $lead->metadata ?? [];
        $platform = trim((string) ($meta['social_platform'] ?? ''));
        if ($platform === '') {
            $src = strtolower((string) $lead->source . ' ' . (string) $lead->website_url);
            $platform = str_contains($src, 'tiktok')
                ? 'TikTok'
                : (str_contains($src, 'facebook') ? 'Facebook' : 'Instagram');
        }

        $handle = $lead->social_handle ?: null;
        $bioSummary = filled($meta['bio_summary'] ?? null) ? trim((string) $meta['bio_summary']) : null;
        $dmForPrice = isset($meta['dm_for_price']) ? (bool) $meta['dm_for_price'] : null;
        $rawProducts = is_array($meta['sample_products'] ?? null) ? $meta['sample_products'] : [];
        $bioLink = filled($meta['bio_link'] ?? null)
            ? trim((string) $meta['bio_link'])
            : (($lead->website_url && !$this->isSocialNetworkUrl($lead->website_url)) ? trim((string) $lead->website_url) : null);

        if (!$bioSummary && $allowLiveLookup && $tenant->isGeminiLive() && ($handle || $lead->business_name)) {
            $found = $this->gemini->analyzeSocialProfileWithWebSearch($tenant, $lead);
            if (is_array($found)) {
                $platform = filled($found['platform'] ?? null) ? trim((string) $found['platform']) : $platform;
                $bioSummary = filled($found['bio_summary'] ?? null) ? trim((string) $found['bio_summary']) : $bioSummary;
                if (!$bioLink && filled($found['bio_link'] ?? null) && !$this->isSocialNetworkUrl((string) $found['bio_link'])) {
                    $bioLink = trim((string) $found['bio_link']);
                }
                if ($dmForPrice === null && isset($found['dm_for_price'])) {
                    $dmForPrice = (bool) $found['dm_for_price'];
                }
                if (empty($rawProducts) && is_array($found['sample_products'] ?? null)) {
                    $rawProducts = $found['sample_products'];
                }
            }
        }

        $products = [];
        foreach (array_slice($rawProducts, 0, 3) as $item) {
            if (!is_array($item) || empty($item['title'])) {
                continue;
            }
            $products[] = [
                'title' => mb_substr(trim((string) $item['title']), 0, 64),
                'price' => filled($item['price'] ?? null) ? trim((string) $item['price']) : 'Escrow Ready',
                'image' => isset($item['image']) && is_string($item['image']) && str_starts_with($item['image'], 'http') ? $item['image'] : null,
            ];
        }

        $bioScan = null;
        if ($bioLink && $this->isSafePublicUrl($bioLink)) {
            $fetched = $prefetchedBio;
            if ($fetched === null && $allowBioFetch) {
                $fetched = $this->fetchSingleWebsite($bioLink);
            }
            if (is_array($fetched) && !empty($fetched['html'])) {
                $bioScan = $this->inspectHtml($fetched['html'] ?? null, $fetched['effective_url'] ?? $bioLink, $fetched['status'] ?? null, $fetched['load_ms'] ?? null);
                if (empty($products) && !empty($bioScan['products'])) {
                    $products = $bioScan['products'];
                }
            }
        }

        $hasProducts = !empty($products) || (bool) ($bioScan['has_products'] ?? false);
        $isEventio = $tenant->slug === 'eventio';

        $score = 78;
        $gaps = [];

        if (!$bioLink || $dmForPrice) {
            $score -= 18;
            $gaps[] = $isEventio
                ? [
                    'title' => "No Self-Serve QR Ticket Link in {$platform} Bio",
                    'severity' => 'high',
                    'detail' => 'Attendees asking for tickets in DMs or comments drop off when they cannot buy in one tap.',
                    'q4i_fix' => 'Place one Eventio link in your bio supporting Bank Transfer, Card & USSD via RexPay.',
                ]
                : [
                    'title' => "No Automated Checkout Link in {$platform} Bio",
                    'severity' => 'high',
                    'detail' => '"DM for price" friction loses impulse buyers who want to see price and pay immediately.',
                    'q4i_fix' => 'Drop a single free Q4I checkout storefront link directly in your bio (₦0/mo).',
                ];
        }

        $score -= 14;
        $gaps[] = $isEventio
            ? [
                'title' => 'Fake Transfer Screenshot Risk at Event Gate',
                'severity' => 'high',
                'detail' => 'Manual bank alerts on WhatsApp slow down check-in lines and invite screenshot fraud.',
                'q4i_fix' => 'Signed QR passes are issued strictly after RexPay confirms cleared funds.',
            ]
            : [
                'title' => 'Manual Bank Transfer & Fake Alert Exposure',
                'severity' => 'high',
                'detail' => 'Accepting transfers straight from social DMs exposes orders to fake screenshot scams.',
                'q4i_fix' => 'Q4I Escrow Vault locks cleared buyer funds before dispatch and releases 24h after PIN.',
            ];

        if (!$isEventio) {
            $score -= 8;
            $gaps[] = [
                'title' => 'Unprotected Pay-on-Delivery & Manual Dispatch',
                'severity' => 'medium',
                'detail' => 'Rejected POD orders waste rider fees and manual courier booking slows fulfillment.',
                'q4i_fix' => 'Automated local & worldwide delivery dispatches only after buyer funds are secured in Q4I Escrow Vault.',
            ];
        }

        $gaps[] = [
            'title' => 'Late-Night Social Inquiries Going Unanswered',
            'severity' => 'medium',
            'detail' => "Buyers scrolling {$platform} after hours often move on if nobody replies within minutes.",
            'q4i_fix' => '24/7 Q4I WhatsApp Closer answers pricing/objections and sends the checkout link instantly.',
        ];

        $score = max(42, min(88, $score));

        return [
            'is_social' => true,
            'platform' => $bioScan && !in_array($bioScan['platform'], ['Website', 'Instagram', 'TikTok'], true)
                ? "{$platform} · {$bioScan['platform']}"
                : $platform,
            'social_handle' => $handle,
            'bio_summary' => $bioSummary,
            'domain' => $handle ?: ($bioLink ? (parse_url($bioLink, PHP_URL_HOST) ?: $bioLink) : ($lead->business_name ?: $lead->name)),
            'has_products' => $hasProducts,
            'products' => $products,
            'gaps' => array_slice($gaps, 0, 4),
            'audit_score' => $score,
            'dm_for_price' => (bool) $dmForPrice,
            'http_status' => $bioScan['http_status'] ?? null,
            'load_ms' => $bioScan['load_ms'] ?? null,
        ];
    }

    /**
     * Build & persist (or update in-place) a Track A (store_preview) or Track B (tech_audit) ProspectAsset for a lead.
     */
    public function buildAssetForLead(
        Tenant $tenant,
        Lead $lead,
        ?string $forcedVariant = null,
        ?array $prefetched = null,
        bool $allowLiveSocialLookup = false,
        ?ProspectAsset $existingAsset = null,
        bool $fastBatch = false
    ): ProspectAsset {
        $isSocialLead = $this->isSocialNetworkUrl($lead->website_url)
            || (!$lead->website_url && filled($lead->social_handle))
            || in_array((string) $lead->source, ['instagram_signal', 'tiktok_signal', 'social_search'], true);

        if ($isSocialLead && ($prefetched === null || empty($prefetched['html']))) {
            $analysis = $this->buildSocialAnalysis($tenant, $lead, $allowLiveSocialLookup, $prefetched, !$fastBatch);
        } else {
            $scan = $prefetched;
            if ($scan === null && filled($lead->website_url) && !$this->isSocialNetworkUrl($lead->website_url)) {
                $scan = $this->fetchSingleWebsite((string) $lead->website_url);
            }

            $rawHtml = (string) ($scan['html'] ?? '');
            $effectiveUrl = filled($scan['effective_url'] ?? null)
                ? (string) $scan['effective_url']
                : $lead->website_url;

            $analysis = $this->inspectHtml(
                $rawHtml !== '' ? $rawHtml : null,
                $effectiveUrl,
                $scan['status'] ?? null,
                $scan['load_ms'] ?? null
            );

            // Upgrade with real full product catalog + high-res photos for Shopify, WooCommerce & catalog pages
            $pricedCount = count(array_filter($analysis['products'] ?? [], fn ($p) => ($p['price'] ?? 'Escrow Ready') !== 'Escrow Ready'));
            if (filled($effectiveUrl) && $pricedCount < 4) {
                $platformLower = strtolower((string) ($analysis['platform'] ?? ''));
                $htmlLower = strtolower($rawHtml);
                $currencySym = $this->detectCurrencySymbol($rawHtml);
                $apiProducts = [];

                $looksShopify = str_contains($platformLower, 'shopify')
                    || str_contains($htmlLower, 'shopify')
                    || str_contains($htmlLower, '/cdn/shop/')
                    || str_contains($htmlLower, '/products/');

                if ($looksShopify) {
                    $apiProducts = $this->fetchShopifyProducts((string) $effectiveUrl, $currencySym, $analysis['store_logo'] ?? null, $fastBatch);
                    if (!empty($apiProducts) && $analysis['platform'] === 'Website') {
                        $analysis['platform'] = 'Shopify';
                    }
                }

                if (empty($apiProducts) && (str_contains($platformLower, 'woocommerce') || str_contains($platformLower, 'wordpress'))) {
                    $apiProducts = $this->fetchWooProducts((string) $effectiveUrl, $fastBatch);
                    if (!empty($apiProducts) && $analysis['platform'] === 'WordPress') {
                        $analysis['platform'] = 'WooCommerce';
                    }
                }

                if (!$fastBatch && empty($apiProducts) && count($analysis['products'] ?? []) < 2 && $rawHtml !== '') {
                    $catalogUrl = $this->discoverCatalogUrl($rawHtml, (string) $effectiveUrl);
                    if ($catalogUrl) {
                        $catScan = $this->fetchSingleWebsite($catalogUrl, 6);
                        if (!empty($catScan['html']) && ($catScan['status'] ?? 0) >= 200 && ($catScan['status'] ?? 0) < 400) {
                            $apiProducts = $this->extractProductsFromDom($catScan['html'], $catScan['effective_url'] ?: $catalogUrl, $analysis['store_logo'] ?? null);
                        }
                    }
                }

                if (!empty($apiProducts)) {
                    $analysis['products'] = $apiProducts;
                    $analysis['has_products'] = true;
                }
            }

            $analysis['is_social'] = false;
            $analysis['social_handle'] = $lead->social_handle ?: null;
            $analysis['bio_summary'] = $lead->metadata['bio_summary'] ?? null;
        }

        $strategy = $tenant->effectiveOutreachStrategy();
        if (in_array($forcedVariant, ['store_preview', 'tech_audit'], true)) {
            $variant = $forcedVariant;
        } elseif ($existingAsset !== null && in_array($existingAsset->variant, ['store_preview', 'tech_audit'], true)) {
            $variant = $existingAsset->variant;
        } elseif (in_array($strategy, ['store_preview', 'tech_audit'], true)) {
            $variant = $strategy;
        } else {
            // ab_auto: match real signal first, otherwise balance 50/50 for clean A/B data
            if ($analysis['has_products']) {
                $variant = 'store_preview';
            } elseif (!empty($analysis['dm_for_price']) && !$analysis['has_products']) {
                $variant = 'tech_audit';
            } elseif (!$lead->website_url && filled($lead->social_handle)) {
                $variant = 'store_preview';
            } elseif (filled($lead->website_url) && (!$analysis['has_products'] || $analysis['audit_score'] < 72)) {
                $variant = 'tech_audit';
            } else {
                $variant = ($lead->id % 2 === 0) ? 'store_preview' : 'tech_audit';
            }
        }

        $biz = $lead->business_name ?: $lead->name;
        $summary = $variant === 'tech_audit'
            ? 'Flagged ' . count($analysis['gaps']) . " conversion & technical gaps on " . ($analysis['domain'] ?: $biz) . " (Score: {$analysis['audit_score']}/100)."
            : "Dedicated free {$tenant->name} preview page built for {$biz} ({$analysis['platform']} signal).";

        $payload = [
            'variant' => $variant,
            'source_url' => $lead->website_url,
            'source_platform' => $analysis['platform'],
            'audit_score' => $analysis['audit_score'],
            'findings' => [
                'is_social' => (bool) ($analysis['is_social'] ?? false),
                'social_handle' => $analysis['social_handle'] ?? null,
                'bio_summary' => $analysis['bio_summary'] ?? null,
                'platform' => $analysis['platform'],
                'domain' => $analysis['domain'],
                'store_logo' => $analysis['store_logo'] ?? null,
                'store_description' => $analysis['store_description'] ?? null,
                'has_products' => $analysis['has_products'],
                'products' => $analysis['products'],
                'gaps' => $analysis['gaps'],
                'load_ms' => $analysis['load_ms'],
                'http_status' => $analysis['http_status'],
                'summary' => $summary,
            ],
        ];

        if ($existingAsset !== null) {
            $existingAsset->update($payload);
            $asset = $existingAsset->fresh();
        } else {
            $token = Str::lower(Str::random(8));
            while (ProspectAsset::where('token', $token)->exists()) {
                $token = Str::lower(Str::random(8));
            }
            $asset = ProspectAsset::create(array_merge([
                'tenant_id' => $tenant->id,
                'lead_id' => $lead->id,
                'token' => $token,
            ], $payload));
        }

        $lead->update(['outreach_variant' => $variant]);

        return $asset;
    }

    /**
     * Generate Track A / Track B outreach copy for both 1-page GSM-7 SMS and detailed Email.
     *
     * @return array{sms: string, email_subject: string, email_body: string}
     */
    public function buildOutreachCopy(Tenant $tenant, Lead $lead, ProspectAsset $asset): array
    {
        $url = $asset->publicUrl();
        $biz = $lead->business_name ?: $lead->name;
        $greeting = $this->cleanGreeting($lead);
        $findings = $asset->findings ?? [];
        $platform = $findings['platform'] ?? ($asset->source_platform ?: 'Instagram');
        $domain = $findings['domain'] ?: $biz;
        $gaps = $findings['gaps'] ?? [];
        $gapCount = max(2, count($gaps));

        if ($asset->variant === 'tech_audit') {
            $isSocial = !empty($findings['is_social']);
            $handle = $findings['social_handle'] ?: $domain;
            $smsRaw = $isSocial
                ? "Hi {$greeting}! Audited {$handle} on {$platform} - flagged {$gapCount} sales leaks. Free fix:"
                : "Hi {$greeting}! Flagged {$gapCount} checkout/conversion gaps on {$domain}. Free fix audit:";
            $sms = $this->sender->formatSinglePageSms($smsRaw, $url, 155);

            $topBullets = '';
            foreach (array_slice($gaps, 0, 3) as $g) {
                $topBullets .= "• {$g['title']}: {$g['detail']}\n";
            }

            $emailSubject = "Flagged {$gapCount} conversion gaps on {$domain}";
            $emailBody = "Hi {$greeting},\n\n"
                . "I was reviewing {$domain} and flagged {$gapCount} technical and checkout gaps that are likely costing you conversions (current score: {$asset->audit_score}/100):\n\n"
                . $topBullets . "\n"
                . "I put together a quick, no-cost fix audit showing each gap alongside how {$tenant->name} resolves it in under 2 minutes.\n\n"
                . "View your audit here: {$url}";

            return [
                'sms' => $sms,
                'email_subject' => $emailSubject,
                'email_body' => $emailBody,
            ];
        }

        // Track A: Instant Storefront / Event Page Preview
        if ($tenant->slug === 'eventio') {
            $smsRaw = "Hi {$greeting}! Built a free Eventio QR ticket preview (0% free, 5% paid). View:";
            $emailSubject = "Built a free QR ticket page preview for {$biz}";
            $emailBody = "Hi {$greeting},\n\n"
                . "I noticed you're promoting events on {$platform} and built out a dedicated Eventio QR ticket page preview for {$biz} with zero upfront cost.\n\n"
                . "• Free Events: ₦0/event\n"
                . "• Paid Tickets: 5% per ticket via RexPay (Bank Transfer, Card & USSD)\n"
                . "• Zero fake transfer screenshots at your gate — signed QR passes only issue after cleared funds.\n\n"
                . "Preview your live page here: {$url}";
        } else {
            $handleTag = !empty($findings['social_handle']) ? " ({$findings['social_handle']})" : '';
            $smsRaw = "Hi {$greeting}! Saw you sell on {$platform}{$handleTag} - free Q4I store (N0/mo, 1.5% fee):";
            $emailSubject = "Built a free Q4I Escrow store preview for {$biz}";
            $emailBody = "Hi {$greeting},\n\n"
                . "I noticed you're selling on {$platform} and built out a dedicated Q4I Social Commerce storefront preview for {$biz} with zero upfront cost — just a 1.5% escrow fee on completed sales (and ₦50 flat bank payout).\n\n"
                . "• Locked Escrow Vault stops fake bank transfer screenshots completely.\n"
                . "• Automated local & worldwide delivery — ship across Nigeria or to international buyers worldwide once funds are locked.\n"
                . "• Funds auto-release 24h after the buyer confirms their 4-digit delivery PIN.\n\n"
                . "Preview your live store here: {$url}";
        }

        return [
            'sms' => $this->sender->formatSinglePageSms($smsRaw, $url, 155),
            'email_subject' => $emailSubject,
            'email_body' => $emailBody,
        ];
    }

    protected function cleanGreeting(Lead $lead): string
    {
        $name = trim((string) $lead->name);
        $biz = trim((string) $lead->business_name);

        if ($name === '' && $biz !== '') {
            return mb_substr($biz, 0, 18) . ' team';
        }
        if ($biz !== '' && strcasecmp($name, $biz) === 0) {
            $short = trim((string) preg_replace('/\b(phone|store|shop|nigeria|ltd|limited|llc|services|global|official)\b/i', '', $biz));
            $short = trim(preg_replace('/\s{2,}/', ' ', $short) ?? $short);

            return mb_substr($short !== '' ? $short : $biz, 0, 16) . ' team';
        }

        $first = explode(' ', $name)[0] ?? 'there';

        return mb_substr($first !== '' ? $first : 'there', 0, 18);
    }
}
