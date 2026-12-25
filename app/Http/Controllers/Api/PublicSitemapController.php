<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductAccurate;
use App\Services\OnlineStockService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicSitemapController extends Controller
{
    public const CACHE_TTL_SECONDS = 3600;

    protected OnlineStockService $onlineStockService;

    public function __construct(OnlineStockService $onlineStockService)
    {
        $this->onlineStockService = $onlineStockService;
    }

    /**
     * Menghasilkan sitemap.xml dinamis berisi halaman kanonikal + seluruh produk aktif & siap jual.
     * Endpoint ini terbuka untuk search engine crawler (bebas X-Client-Key).
     */
    public function index(): Response
    {
        $baseUrl = rtrim((string) config('app.storefront_url', 'https://syihabstore.id'), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://syihabstore.id';
        }

        $cacheKey = 'public_sitemap_xml_v3:' . md5($baseUrl);

        $xml = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($baseUrl) {
            return $this->buildSitemapXml($baseUrl);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    protected function buildSitemapXml(string $baseUrl): string
    {
        $todayAtom = now()->toAtomString();
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">',
        ];

        $staticRoutes = [
            ['path' => '/', 'changefreq' => 'daily', 'priority' => '1.0'],
            ['path' => '/hp-baru', 'changefreq' => 'daily', 'priority' => '0.9'],
            ['path' => '/hp-second', 'changefreq' => 'daily', 'priority' => '0.9'],
            ['path' => '/flash-sale', 'changefreq' => 'daily', 'priority' => '0.9'],
            ['path' => '/katalog', 'changefreq' => 'daily', 'priority' => '0.9'],
            ['path' => '/tukartambah', 'changefreq' => 'weekly', 'priority' => '0.9'],
            ['path' => '/simulasi-kredit', 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['path' => '/faq', 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['path' => '/kontak', 'changefreq' => 'monthly', 'priority' => '0.7'],
        ];

        foreach ($staticRoutes as $route) {
            $loc = $route['path'] === '/' ? $baseUrl . '/' : $baseUrl . $route['path'];
            $lines[] = $this->renderUrlEntry(
                $loc,
                $todayAtom,
                $route['changefreq'],
                $route['priority']
            );
        }

        $onlineWarehouses = $this->onlineStockService->getOnlineWarehouses(null, 'any');
        $onlineWhIds = $onlineWarehouses->pluck('id')->map(fn($id) => (int) $id)->filter(fn($id) => $id > 0)->values()->all();

        if (!empty($onlineWhIds)) {
            $variantTypes = [
                ProductAccurate::class,
                'App\\Models\\ProductAccurate',
                'ProductAccurate',
            ];

            $products = ProductAccurate::query()
                ->with([
                    'media',
                    'mediaSource.media',
                    'mediaSource.product.media',
                    'product.media',
                    'productVariants.media',
                    'secondProductVariants.media',
                ])
                ->whereHas('businessUnit', function ($buQuery) {
                    $buQuery->where('is_active', true)->where('is_visible_mobile', true);
                })
                ->where(function ($q) {
                    $q->whereNull('product_accurates.is_addon')
                        ->orWhere('product_accurates.is_addon', false)
                        ->orWhere('product_accurates.is_addon', 0);
                })
                ->where(function ($root) use ($onlineWhIds, $variantTypes) {
                    $root->where(function ($reg) use ($onlineWhIds, $variantTypes) {
                        $reg->where('product_accurates.base_price', '>', 0)
                            ->whereExists(function ($ws) use ($onlineWhIds, $variantTypes) {
                                $ws->select(DB::raw(1))
                                    ->from('warehouse_stocks as ws')
                                    ->whereColumn('ws.variant_id', 'product_accurates.id')
                                    ->whereIn('ws.variant_type', $variantTypes)
                                    ->whereIn('ws.warehouse_id', $onlineWhIds)
                                    ->where('ws.stock', '>', 0);
                            });
                    })->orWhereExists(function ($psn) use ($onlineWhIds) {
                        $psn->select(DB::raw(1))
                            ->from('product_serial_numbers as psn')
                            ->whereColumn('psn.product_accurate_id', 'product_accurates.id')
                            ->where('psn.status', 'Available')
                            ->whereNotNull('psn.sell_price')
                            ->where('psn.sell_price', '>', 0)
                            ->whereIn('psn.warehouse_id', $onlineWhIds);
                    });
                })
                ->orderByDesc('product_accurates.updated_at')
                ->limit(5000)
                ->get();

            foreach ($products as $product) {
                $lastmod = $product->updated_at ? $product->updated_at->toAtomString() : $todayAtom;
                $coverUrl = $product->getEffectiveCoverUrl();
                $validImageUrl = ($coverUrl && preg_match('/^https?:\/\//i', $coverUrl)) ? $coverUrl : null;

                $lines[] = $this->renderUrlEntry(
                    $baseUrl . $this->buildProductPath($product->id, $product->name),
                    $lastmod,
                    'daily',
                    '0.8',
                    $validImageUrl,
                    $validImageUrl ? (string) $product->name : null
                );
            }
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }

    protected function renderUrlEntry(
        string $loc,
        string $lastmod,
        string $changefreq,
        string $priority,
        ?string $imageUrl = null,
        ?string $imageTitle = null
    ): string {
        $entry = [
            '  <url>',
            '    <loc>' . $this->escapeXml($loc) . '</loc>',
            '    <lastmod>' . $this->escapeXml($lastmod) . '</lastmod>',
            '    <changefreq>' . $this->escapeXml($changefreq) . '</changefreq>',
            '    <priority>' . $this->escapeXml($priority) . '</priority>',
        ];

        if ($imageUrl !== null && $imageUrl !== '') {
            $entry[] = '    <image:image>';
            $entry[] = '      <image:loc>' . $this->escapeXml($imageUrl) . '</image:loc>';
            if ($imageTitle !== null && trim($imageTitle) !== '') {
                $entry[] = '      <image:title>' . $this->escapeXml(trim($imageTitle)) . '</image:title>';
            }
            $entry[] = '    </image:image>';
        }

        $entry[] = '  </url>';

        return implode("\n", $entry);
    }

    protected function buildProductPath($id, ?string $name): string
    {
        $slug = Str::slug((string) $name, '-');
        if (strlen($slug) > 80) {
            $slug = rtrim(substr($slug, 0, 80), '-');
        }
        return $slug !== '' ? "/produk/{$id}-{$slug}" : "/produk/{$id}";
    }

    protected function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }
}
