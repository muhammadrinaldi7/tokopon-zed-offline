<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Services\BannerImageService;
use App\Services\StoreAboutProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AboutProfileController extends Controller
{
    public function __construct(
        protected StoreAboutProfileService $service
    ) {}

    public function index(): Response
    {
        $paymentCategories = [];
        foreach (StoreAboutProfileService::PAYMENT_CATEGORIES as $key => $label) {
            $paymentCategories[] = ['key' => $key, 'label' => $label];
        }

        return Inertia::render('AboutProfile/Index', [
            'config' => $this->service->getFullConfig(),
            'socialPlatforms' => StoreAboutProfileService::SOCIAL_PLATFORMS,
            'paymentCategories' => $paymentCategories,
            'highlightIcons' => StoreAboutProfileService::HIGHLIGHT_ICONS,
            'publicApiUrl' => '/api/v1/public/about',
        ]);
    }

    public function saveProfile(Request $request, BannerImageService $imageService): RedirectResponse
    {
        $validated = $request->validate([
            'brand_name' => 'required|string|max:120',
            'tagline' => 'nullable|string|max:200',
            'headline' => 'nullable|string|max:200',
            'founded_year' => 'nullable|string|max:10',
            'story' => 'nullable|string|max:5000',
            'vision' => 'nullable|string|max:1500',
            'mission' => 'nullable|string|max:1500',
            'hero_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'remove_hero_image' => 'nullable|boolean',
            'stats' => 'nullable|array|max:8',
            'stats.*.label' => 'nullable|string|max:80',
            'stats.*.value' => 'nullable|string|max:40',
        ]);

        if ($request->hasFile('hero_image')) {
            $validated['hero_image_url'] = $imageService->storeCompressed(
                $request->file('hero_image'),
                'public',
                'about',
                'about-hero'
            );
        } elseif (!empty($validated['remove_hero_image'])) {
            $validated['hero_image_url'] = null;
        }

        $this->service->saveProfile($validated);

        return redirect()->back()->with('success', 'Profil & cerita toko berhasil disimpan.');
    }

    public function saveSocials(Request $request): RedirectResponse
    {
        $allowedPlatforms = array_column(StoreAboutProfileService::SOCIAL_PLATFORMS, 'key');

        $validated = $request->validate([
            'socials' => 'required|array|max:30',
            'socials.*.id' => 'nullable|string|max:60',
            'socials.*.platform' => 'required|string|in:' . implode(',', $allowedPlatforms),
            'socials.*.label' => 'required|string|max:80',
            'socials.*.handle' => 'nullable|string|max:100',
            'socials.*.url' => 'required|string|max:500',
            'socials.*.description' => 'nullable|string|max:200',
            'socials.*.is_active' => 'nullable|boolean',
        ]);

        $this->service->saveSocials($validated['socials']);

        return redirect()->back()->with('success', 'Daftar media sosial & marketplace berhasil disimpan.');
    }

    public function savePayments(Request $request): RedirectResponse
    {
        $allowedCategories = array_keys(StoreAboutProfileService::PAYMENT_CATEGORIES);

        $validated = $request->validate([
            'payments' => 'required|array|max:40',
            'payments.*.id' => 'nullable|string|max:60',
            'payments.*.category' => 'required|string|in:' . implode(',', $allowedCategories),
            'payments.*.name' => 'required|string|max:100',
            'payments.*.description' => 'nullable|string|max:240',
            'payments.*.logo_url' => 'nullable|string|max:500',
            'payments.*.is_active' => 'nullable|boolean',
        ]);

        $this->service->savePaymentShowcase($validated['payments']);

        return redirect()->back()->with('success', 'Showcase metode pembayaran & cicilan berhasil disimpan.');
    }

    public function uploadPaymentLogo(Request $request, BannerImageService $imageService): JsonResponse
    {
        $request->validate([
            'logo' => 'required|file|mimes:jpeg,png,jpg,webp,svg|max:2048',
        ]);

        $url = $imageService->storeCompressed(
            $request->file('logo'),
            'public',
            'about/payments',
            'pay'
        );

        return response()->json([
            'success' => true,
            'url' => $url,
        ]);
    }

    public function saveHighlightsContact(Request $request): RedirectResponse
    {
        $allowedIcons = array_column(StoreAboutProfileService::HIGHLIGHT_ICONS, 'key');

        $validated = $request->validate([
            'highlights' => 'nullable|array|max:12',
            'highlights.*.id' => 'nullable|string|max:60',
            'highlights.*.icon' => 'required|string|in:' . implode(',', $allowedIcons),
            'highlights.*.title' => 'required|string|max:100',
            'highlights.*.description' => 'nullable|string|max:300',
            'highlights.*.is_active' => 'nullable|boolean',
            'contact' => 'required|array',
            'contact.whatsapp' => 'nullable|string|max:30',
            'contact.phone' => 'nullable|string|max:30',
            'contact.email' => 'nullable|email|max:120',
            'contact.operating_hours' => 'nullable|string|max:160',
            'contact.head_office_address' => 'nullable|string|max:500',
            'contact.maps_url' => 'nullable|string|max:500',
        ]);

        $this->service->saveHighlightsAndContact(
            $validated['highlights'] ?? [],
            $validated['contact']
        );

        return redirect()->back()->with('success', 'Keunggulan toko & kontak pusat berhasil disimpan.');
    }

    public function seedDefaults(): RedirectResponse
    {
        $this->service->seedDefaults();

        return redirect()->back()->with('success', 'Template default Profil & Tentang Kami berhasil dimuat.');
    }
}
