<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\ChatQuickReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ChatQuickReplyController extends Controller
{
    /**
     * Daftar template balas cepat (semua CS dapat membaca; Admin/Supervisor bisa melihat yang nonaktif).
     */
    public function index(Request $request): JsonResponse
    {
        ChatQuickReply::ensurePermissionExist();
        ChatQuickReply::ensureDefaultsExist();

        $canManage = ChatQuickReply::userCanManage(Auth::user());
        $includeInactive = $canManage && $request->boolean('include_inactive', false);

        $query = ChatQuickReply::with('businessUnit:id,name')
            ->orderBy('sort_order')
            ->orderBy('id');

        if (!$includeInactive) {
            $query->where('is_active', true);
        }

        $items = $query->get()->map(fn (ChatQuickReply $qr) => $qr->toFrontendArray())->values();

        return response()->json([
            'success' => true,
            'canManage' => $canManage,
            'quickReplies' => $items,
        ]);
    }

    /**
     * Buat template balas cepat baru (hanya Admin / Supervisor dengan izin manage-chat-quick-replies).
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeManager();

        $normalizedShortcut = $this->normalizeShortcut($request->input('shortcut'));
        $request->merge(['shortcut' => $normalizedShortcut]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'shortcut' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('chat_quick_replies', 'shortcut')->whereNotNull('shortcut'),
            ],
            'category' => ['nullable', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:3000'],
            'business_unit_id' => ['nullable', 'integer', 'exists:business_units,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'shortcut.regex' => 'Shortcut hanya boleh berisi huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'shortcut.unique' => 'Shortcut "/" tersebut sudah digunakan oleh template lain.',
        ]);

        $nextSort = $validated['sort_order'] ?? ((int) ChatQuickReply::max('sort_order') + 1);

        $quickReply = ChatQuickReply::create([
            'title' => trim($validated['title']),
            'shortcut' => $normalizedShortcut,
            'category' => trim((string) ($validated['category'] ?? '')) ?: 'Umum',
            'message' => trim($validated['message']),
            'business_unit_id' => $validated['business_unit_id'] ?? null,
            'sort_order' => $nextSort,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => Auth::id(),
            'updated_by' => Auth::id(),
        ]);

        $quickReply->load('businessUnit:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Template balas cepat berhasil ditambahkan.',
            'quickReply' => $quickReply->toFrontendArray(),
        ], 201);
    }

    /**
     * Perbarui template balas cepat (khusus Admin / Supervisor).
     */
    public function update(Request $request, ChatQuickReply $quickReply): JsonResponse
    {
        $this->authorizeManager();

        $normalizedShortcut = $this->normalizeShortcut($request->input('shortcut'));
        $request->merge(['shortcut' => $normalizedShortcut]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'shortcut' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('chat_quick_replies', 'shortcut')
                    ->ignore($quickReply->id)
                    ->whereNotNull('shortcut'),
            ],
            'category' => ['nullable', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:3000'],
            'business_unit_id' => ['nullable', 'integer', 'exists:business_units,id'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'shortcut.regex' => 'Shortcut hanya boleh berisi huruf kecil, angka, tanda hubung (-), atau garis bawah (_).',
            'shortcut.unique' => 'Shortcut "/" tersebut sudah digunakan oleh template lain.',
        ]);

        $quickReply->update([
            'title' => trim($validated['title']),
            'shortcut' => $normalizedShortcut,
            'category' => trim((string) ($validated['category'] ?? '')) ?: 'Umum',
            'message' => trim($validated['message']),
            'business_unit_id' => $validated['business_unit_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? $quickReply->sort_order,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $quickReply->is_active,
            'updated_by' => Auth::id(),
        ]);

        $quickReply->load('businessUnit:id,name');

        return response()->json([
            'success' => true,
            'message' => 'Template balas cepat berhasil diperbarui.',
            'quickReply' => $quickReply->toFrontendArray(),
        ]);
    }

    /**
     * Aktifkan / nonaktifkan template (khusus Admin / Supervisor).
     */
    public function toggleActive(ChatQuickReply $quickReply): JsonResponse
    {
        $this->authorizeManager();

        $quickReply->update([
            'is_active' => !$quickReply->is_active,
            'updated_by' => Auth::id(),
        ]);

        $quickReply->load('businessUnit:id,name');

        return response()->json([
            'success' => true,
            'message' => $quickReply->is_active ? 'Template diaktifkan.' : 'Template dinonaktifkan.',
            'quickReply' => $quickReply->toFrontendArray(),
        ]);
    }

    /**
     * Hapus template balas cepat (khusus Admin / Supervisor).
     */
    public function destroy(ChatQuickReply $quickReply): JsonResponse
    {
        $this->authorizeManager();

        $quickReply->delete();

        return response()->json([
            'success' => true,
            'message' => 'Template balas cepat berhasil dihapus.',
        ]);
    }

    protected function authorizeManager(): void
    {
        ChatQuickReply::ensurePermissionExist();

        if (!ChatQuickReply::userCanManage(Auth::user())) {
            abort(403, 'Hanya Admin / Supervisor yang memiliki izin mengelola template balas cepat.');
        }
    }

    protected function normalizeShortcut($raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $clean = ltrim(trim((string) $raw), '/');
        if ($clean === '') {
            return null;
        }

        return Str::lower($clean);
    }
}
