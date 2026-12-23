<?php

namespace App\Services\Documents;

use App\Exceptions\AccountingException;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * مرفقات المستندات (صور الفواتير والإيصالات وملفات PDF):
 * تُحفظ في storage/app/private/attachments (غير متاحة للعامة) وتُعرض فقط لمن يملك صلاحية المستند.
 * الصور تُصغَّر في المتصفح قبل الرفع، ويُعاد ضغطها هنا إن وصلت كبيرة (حد أقصى 1600 بكسل).
 */
class AttachmentService
{
    public const MAX_SIDE = 1600;

    public const MAX_BYTES = 8 * 1024 * 1024;

    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function store(Model $doc, UploadedFile $file, User $user): Attachment
    {
        if (! $file->isValid()) {
            throw new AccountingException('تعذر رفع الملف، حاول مرة أخرى.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new AccountingException('الملف أكبر من 8 ميجا.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! isset(self::MIMES[$mime])) {
            throw new AccountingException('يُقبل فقط صور (JPG, PNG, WEBP) أو ملف PDF.');
        }
        if (Attachment::where('attachable_type', $doc::class)->where('attachable_id', $doc->getKey())->count() >= Attachment::MAX_PER_DOCUMENT) {
            throw new AccountingException('الحد الأقصى '.Attachment::MAX_PER_DOCUMENT.' مرفقات للمستند الواحد.');
        }
        $bytes = file_get_contents($file->getRealPath());
        if ($mime !== 'application/pdf' && ($shrunk = $this->shrink($bytes, $mime))) {
            [$bytes, $mime] = $shrunk;
        }
        $path = 'attachments/'.now()->format('Y/m').'/'.Str::uuid().'.'.self::MIMES[$mime];
        Storage::disk('local')->put($path, $bytes);
        $a = Attachment::create([
            'attachable_type' => $doc::class, 'attachable_id' => $doc->getKey(), 'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 180, ''), 'mime' => $mime, 'size' => strlen($bytes), 'uploaded_by' => $user->id,
        ]);
        AuditLog::record('attachment.add', 'إرفاق مستند: '.($a->original_name ?: basename($path)), $doc, ['attachment' => $a->id, 'size' => $a->size]);

        return $a;
    }

    public function delete(Attachment $a, User $user): void
    {
        $doc = $a->attachable;
        Storage::disk('local')->delete($a->path);
        $a->delete();
        AuditLog::record('attachment.delete', 'حذف مرفق: '.($a->original_name ?: basename($a->path)), $doc, ['attachment' => $a->id]);
    }

    /** صورة كبيرة (وصلت دون ضغط المتصفح): تُصغّر إلى 1600 بكسل وتُحفظ JPEG بجودة 80 مع تصحيح اتجاه صور الهاتف */
    private function shrink(string $bytes, string $mime): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! ($info = @getimagesizefromstring($bytes))) {
            return null;
        }
        [$w, $h] = $info;
        if (max($w, $h) <= self::MAX_SIDE && strlen($bytes) <= 700 * 1024) {
            return null;
        }
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes))['Orientation'] ?? 1);
            $src = match ($o) { 3 => imagerotate($src, 180, 0), 6 => imagerotate($src, -90, 0), 8 => imagerotate($src, 90, 0), default => $src };
            [$w, $h] = [imagesx($src), imagesy($src)];
        }
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // خلفية بيضاء للصور الشفافة
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 80);
        $out = ob_get_clean();

        return [$out, 'image/jpeg'];
    }
}
