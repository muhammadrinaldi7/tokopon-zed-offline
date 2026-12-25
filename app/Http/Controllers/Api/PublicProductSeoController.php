<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductAccurate;
use App\Services\EcommerceCatalogExclusionService;
use App\Services\OnlineStockService;
use App\Services\SecondUnitShowcaseService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicProductSeoController extends Controller
{
    public const CACHE_TTL_SECONDS = 900;

    protected OnlineStockService $onlineStockService;
    protected SecondUnitShowcaseService $secondUnitService;
    protected EcommerceCatalogExclusionService $catalogExclusionService;

    public function __construct(
        OnlineStockService $onlineStockService,
        SecondUnitShowcaseService $secondUnitService,
        EcommerceCatalogExclusionService $catalogExclusionService
    ) {
        $this->onlineStockService = $onlineStockService;
        $this->secondUnitService = $secondUnitService;
        $this->catalogExclusionService = $catalogExclusionService;
    }

    /**
     * Menghasilkan HTML SEO ringan (OG tags, Twitter Card, Canonical, JSON-LD Product & BreadcrumbList)
     * untuk crawler search engine & preview media sosial pada rute /produk/{id}.
     */
    public function show(string $id): Response
    {
        $baseUrl = rtrim((string) config('app.storefront_url', 'https://syihabstore.id'), '/');
        if ($baseUrl === '') {
            $baseUrl = 'https://syihabstore.id';
        }

        $lookupKey = $this->extractLookupKey($id);
        $cacheKey = 'public_product_seo_html_v2:' . $lookupKey . ':' . md5($baseUrl);

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['status'], $cached['html'])) {
            $maxAge = ((int) $cached['status'] === 200) ? self::CACHE_TTL_SECONDS : 300;
            return response((string) $cached['html'], (int) $cached['status'], [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => "public, max-age={$maxAge}",
            ]);
        }

        $product = $this->findProduct($lookupKey);

        if (!$product || $this->catalogExclusionService->isProductExcluded($product)) {
            $html = $this->renderNotFoundHtml($baseUrl);
            Cache::put($cacheKey, ['status' => 404, 'html' => $html], 300);

            return response($html, 404, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'public, max-age=300',
            ]);
        }

        $isSecond = $this->secondUnitService->isSecondProduct($product);
        $isSecondSerialized = $isSecond && (bool) $product->has_sn;

        $price = (float) ($product->base_price ?? 0);
        $inStock = false;

        if ($isSecondSerialized) {
            $secondUnits = $this->secondUnitService->getAvailableUnitsForProduct($product);
            $unitPrices = array_values(
                array_filter(
                    array_map(fn($u) => (float) ($u['price'] ?? 0), $secondUnits),
                    fn($p) => $p > 0
                )
            );
            if (!empty($unitPrices)) {
                $price = (float) min($unitPrices);
            }
            $inStock = !empty($secondUnits);
        } else {
            $onlineWarehouses = $this->onlineStockService->getOnlineWarehouses(null, 'any');
            $onlineWhIds = $onlineWarehouses
                ->pluck('id')
                ->map(fn($whId) => (int) $whId)
                ->filter(fn($whId) => $whId > 0)
                ->values()
                ->all();

            if (!empty($onlineWhIds)) {
                $variantTypes = [
                    ProductAccurate::class,
                    'App\\Models\\ProductAccurate',
                    'ProductAccurate',
                ];

                $inStock = DB::table('warehouse_stocks')
                    ->where('variant_id', $product->id)
                    ->whereIn('variant_type', $variantTypes)
                    ->whereIn('warehouse_id', $onlineWhIds)
                    ->where('stock', '>', 0)
                    ->exists();
            }
        }

        $html = $this->renderProductHtml($baseUrl, $product, $price, $inStock, $isSecond);
        Cache::put($cacheKey, ['status' => 200, 'html' => $html], self::CACHE_TTL_SECONDS);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'public, max-age=' . self::CACHE_TTL_SECONDS,
        ]);
    }

    protected function findProduct(string $identifier): ?ProductAccurate
    {
        if ($identifier === '') {
            return null;
        }

        $relations = [
            'businessUnit',
            'media',
            'mediaSource.media',
            'mediaSource.product.media',
            'product.media',
            'productVariants.media',
            'secondProductVariants.media',
        ];

        $query = ProductAccurate::query()->with($relations);

        if (ctype_digit($identifier)) {
            $found = $query->where('id', (int) $identifier)->first();
            if ($found) {
                return $found;
            }
        }

        return ProductAccurate::query()
            ->with($relations)
            ->where('item_no', $identifier)
            ->first();
    }

    protected function renderProductHtml(
        string $baseUrl,
        ProductAccurate $product,
        float $price,
        bool $inStock,
        bool $isSecond
    ): string {
        $name = trim((string) ($product->name ?? 'Produk Syihab Store'));
        $brand = trim((string) ($product->brandName ?? $product->brand ?? ''));
        $category = trim((string) ($product->categoryName ?? $product->category ?? ''));
        $canonicalUrl = $baseUrl . $this->buildProductPath($product->id, $product->name);
        $organizationId = $baseUrl . '/#organization';

        $formattedPrice = $price > 0 ? 'Rp ' . number_format((int) round($price), 0, ',', '.') : '';
        $conditionText = $isSecond
            ? 'Unit Second Berkualitas & Lolos QC'
            : 'Unit Baru Garansi Resmi';
        $stockText = $inStock ? 'Stok Tersedia' : 'Stok Habis';

        $title = $name . ($formattedPrice !== '' ? " - {$formattedPrice}" : '') . ' • Syihab Store';
        $description = "Beli {$name} ({$conditionText})"
            . ($formattedPrice !== '' ? " harga {$formattedPrice}" : '')
            . ' di Syihab Store Kalimantan. Tersedia cicilan ringan & tukar tambah.';

        $coverUrl = $product->getEffectiveCoverUrl();
        $ogImage = ($coverUrl && preg_match('/^https?:\/\//i', $coverUrl))
            ? $coverUrl
            : $baseUrl . '/logo.png';

        $productSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $name,
            'description' => $description,
            'sku' => (string) ($product->item_no ?: $product->id),
            'image' => [$ogImage],
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonicalUrl,
                'priceCurrency' => 'IDR',
                'availability' => $inStock
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'itemCondition' => $isSecond
                    ? 'https://schema.org/UsedCondition'
                    : 'https://schema.org/NewCondition',
                'seller' => [
                    '@type' => 'Organization',
                    '@id' => $organizationId,
                    'name' => 'Syihab Store',
                ],
            ],
        ];
        if ($price > 0) {
            $productSchema['offers']['price'] = (int) round($price);
        }
        if ($brand !== '') {
            $productSchema['brand'] = [
                '@type' => 'Brand',
                'name' => $brand,
            ];
        }
        if ($category !== '') {
            $productSchema['category'] = $category;
        }

        $breadcrumbItems = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Beranda',
                'item' => $baseUrl . '/',
            ],
            [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $isSecond ? 'HP Second' : 'HP Baru',
                'item' => $baseUrl . ($isSecond ? '/hp-second' : '/hp-baru'),
            ],
        ];
        if ($brand !== '') {
            $breadcrumbItems[] = [
                '@type' => 'ListItem',
                'position' => 3,
                'name' => $brand,
                'item' => $baseUrl . '/katalog?brand=' . rawurlencode($brand),
            ];
        }
        $breadcrumbItems[] = [
            '@type' => 'ListItem',
            'position' => count($breadcrumbItems) + 1,
            'name' => $name,
            'item' => $canonicalUrl,
        ];

        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $breadcrumbItems,
        ];

        $escTitle = $this->esc($title);
        $escDesc = $this->esc($description);
        $escCanonical = $this->esc($canonicalUrl);
        $escImage = $this->esc($ogImage);
        $escName = $this->esc($name);
        $escCondition = $this->esc($conditionText);
        $escStock = $this->esc($stockText);
        $escCatalogUrl = $this->esc($baseUrl . '/katalog');
        $escPriceHtml = $formattedPrice !== '' ? '<p><strong>' . $this->esc($formattedPrice) . '</strong></p>' : '';

        $ogPriceMeta = $price > 0
            ? "\n  <meta property=\"product:price:amount\" content=\"" . $this->esc((string) (int) round($price)) . "\" />\n  <meta property=\"product:price:currency\" content=\"IDR\" />"
            : '';

        $productJsonLd = json_encode($productSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $breadcrumbJsonLd = json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);

        return <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{$escTitle}</title>
  <meta name="description" content="{$escDesc}" />
  <meta name="robots" content="index, follow" />
  <link rel="canonical" href="{$escCanonical}" />
  <meta property="og:type" content="product" />
  <meta property="og:site_name" content="Syihab Store" />
  <meta property="og:title" content="{$escTitle}" />
  <meta property="og:description" content="{$escDesc}" />
  <meta property="og:url" content="{$escCanonical}" />
  <meta property="og:image" content="{$escImage}" />{$ogPriceMeta}
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="{$escTitle}" />
  <meta name="twitter:description" content="{$escDesc}" />
  <meta name="twitter:image" content="{$escImage}" />
  <script type="application/ld+json">{$productJsonLd}</script>
  <script type="application/ld+json">{$breadcrumbJsonLd}</script>
</head>
<body>
  <main>
    <h1>{$escName}</h1>
    {$escPriceHtml}
    <p>{$escCondition} &middot; {$escStock}</p>
    <img src="{$escImage}" alt="{$escName}" />
    <p>{$escDesc}</p>
    <p><a href="{$escCanonical}">Lihat Detail Produk</a> &middot; <a href="{$escCatalogUrl}">Kembali ke Katalog Syihab Store</a></p>
  </main>
</body>
</html>
HTML;
    }

    protected function renderNotFoundHtml(string $baseUrl): string
    {
        $escHome = $this->esc($baseUrl . '/');
        $escCatalog = $this->esc($baseUrl . '/katalog');

        return <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Produk Tidak Ditemukan • Syihab Store</title>
  <meta name="description" content="Produk tidak ditemukan atau sudah tidak tersedia di Syihab Store." />
  <meta name="robots" content="noindex, follow" />
</head>
<body>
  <main>
    <h1>Produk Tidak Ditemukan</h1>
    <p>Produk yang Anda cari tidak tersedia atau telah dihapus dari katalog Syihab Store.</p>
    <p><a href="{$escHome}">Beranda</a> &middot; <a href="{$escCatalog}">Lihat Katalog</a></p>
  </main>
</body>
</html>
HTML;
    }

    protected function extractLookupKey(string $identifier): string
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            return '';
        }
        if (preg_match('/^(\d+)(?:-|$)/', $trimmed, $matches)) {
            return $matches[1];
        }
        return $trimmed;
    }

    protected function buildProductPath($id, ?string $name): string
    {
        $slug = Str::slug((string) $name, '-');
        if (strlen($slug) > 80) {
            $slug = rtrim(substr($slug, 0, 80), '-');
        }
        return $slug !== '' ? "/produk/{$id}-{$slug}" : "/produk/{$id}";
    }

    protected function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
