<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\Documents\AttachmentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function store(Request $request, string $type, int $id, AttachmentService $service)
    {
        abort_unless(isset(Attachment::TYPES[$type]), 404);
        $doc = Attachment::TYPES[$type][0]::findOrFail($id);
        abort_unless(self::canUpload($request->user(), $doc), 403);
        $request->validate(['files' => 'required|array|max:10', 'files.*' => 'required|file|max:8192'],
            ['files.*.max' => 'الملف أكبر من 8 ميجا.', 'files.*.file' => 'تعذر رفع الملف — قد يكون أكبر من الحد المسموح في الخادم.', 'files.*.uploaded' => 'تعذر رفع الملف — قد يكون أكبر من الحد المسموح في الخادم.', 'files.required' => 'اختر صورة أو ملفاً.']);
        $made = [];
        foreach ($request->file('files') as $f) {
            $made[] = $service->store($doc, $f, $request->user());
        }
        if ($request->expectsJson()) {
            return response()->json(['count' => count($made)]);
        }

        return back()->with('success', 'أُرفق '.count($made).' ملف.');
    }

    public function show(Request $request, Attachment $attachment)
    {
        abort_unless($attachment->attachable && self::canView($request->user(), $attachment->attachable), 403);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);
        $name = $attachment->original_name ?: basename($attachment->path);

        return response()->file(Storage::disk('local')->path($attachment->path), [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.basename($attachment->path).'"; filename*=UTF-8\'\''.rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function destroy(Request $request, Attachment $attachment, AttachmentService $service)
    {
        $user = $request->user();
        abort_unless($attachment->attachable && self::canDelete($user, $attachment), 403);
        $service->delete($attachment, $user);

        return back()->with('success', 'حُذف المرفق.');
    }

    private static function branchOk($user, Model $doc): bool
    {
        $ids = $user->allowedBranchIds();
        $branch = $doc->getAttribute('branch_id');

        return ! $ids || ! $branch || in_array((int) $branch, array_map('intval', $ids), true);
    }

    private static function custodyEntry(Model $doc): bool
    {
        return $doc instanceof \App\Models\JournalEntry && str_starts_with((string) $doc->source_type, 'custody_');
    }

    public static function canView($user, Model $doc): bool
    {
        $type = Attachment::typeOf($doc);
        if (! $type || ! self::branchOk($user, $doc)) {
            return false;
        }
        foreach (Attachment::TYPES[$type][1] as $perm) {
            if ($perm === 'custody.manage' && ! self::custodyEntry($doc)) {
                continue;
            }
            if ($user->can($perm)) {
                return true;
            }
        }

        return false;
    }

    public static function canUpload($user, Model $doc): bool
    {
        $type = Attachment::typeOf($doc);
        if (! $type || ! self::canView($user, $doc)) {
            return false;
        }
        foreach (Attachment::TYPES[$type][2] as $perm) {
            if ($perm === 'custody.manage' && ! self::custodyEntry($doc)) {
                continue;
            }
            if ($user->can($perm)) {
                return true;
            }
        }

        return false;
    }

    /** الحذف: من رفع المرفق (وما زال يملك صلاحية الإرفاق) أو المدير */
    public static function canDelete($user, Attachment $a): bool
    {
        return $user->can('settings.manage') || ($a->uploaded_by === $user->id && self::canUpload($user, $a->attachable));
    }
}
