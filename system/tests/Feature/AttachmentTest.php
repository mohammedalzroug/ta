<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Attachment;
use App\Models\JournalEntry;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Models\Voucher;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** صور ومستندات مرفقة بفواتير المشتريات والسندات والقيود */
class AttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\BaseSeeder::class);
        $this->seed(DemoSeeder::class);
        Storage::fake('local');
    }

    private function photo(int $w = 3000, int $h = 2000): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 220, 255));
        for ($i = 0; $i < 400; $i++) {
            imageline($im, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'ph').'.jpg';
        imagejpeg($im, $path, 95);

        return new UploadedFile($path, 'فاتورة المورد.jpg', 'image/jpeg', null, true);
    }

    public function test_upload_view_and_delete_on_voucher_purchase_and_journal(): void
    {
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);
        $v = Voucher::first();
        $this->get(route('vouchers.show', $v))->assertOk()->assertSee('إرفاق صورة / PDF');

        $this->postJson(route('attachments.store', ['voucher', $v->id]), ['files' => [$this->photo()]])->assertOk()->assertJson(['count' => 1]);
        $a = Attachment::first();
        $this->assertSame(Voucher::class, $a->attachable_type);
        $this->assertSame('image/jpeg', $a->mime);
        Storage::disk('local')->assertExists($a->path);
        $this->assertStringStartsWith('attachments/', $a->path);
        // صُغّرت إلى 1600 بكسل
        $size = getimagesizefromstring(Storage::disk('local')->get($a->path));
        $this->assertSame(1600, max($size[0], $size[1]));
        $this->get(route('vouchers.show', $v))->assertSee('فاتورة المورد.jpg');
        $this->get(route('attachments.show', $a))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // PDF مقبول، وملف غير صورة يُرفض
        $pdf = UploadedFile::fake()->createWithContent('عقد.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->postJson(route('attachments.store', ['purchase', PurchaseInvoice::first()->id]), ['files' => [$pdf]])->assertOk();
        $this->assertSame('application/pdf', Attachment::latest('id')->first()->mime);
        $bad = UploadedFile::fake()->createWithContent('صورة.jpg', 'MZ this is not an image');
        $this->postJson(route('attachments.store', ['voucher', $v->id]), ['files' => [$bad]])->assertStatus(422);
        $this->get(route('purchases.show', PurchaseInvoice::first()))->assertSee('عقد.pdf');

        // قيد يومية
        $e = JournalEntry::first();
        $this->postJson(route('attachments.store', ['journal', $e->id]), ['files' => [$this->photo(800, 600)]])->assertOk();
        $this->get(route('journal.show', $e))->assertSee('المرفقات');

        // الكاشير لا يرى ولا يرفع ولا يحذف
        $cashier = User::where('username', 'cashier1')->first();
        $this->actingAs($cashier)->get(route('attachments.show', $a))->assertForbidden();
        $this->postJson(route('attachments.store', ['voucher', $v->id]), ['files' => [$this->photo(100, 100)]])->assertForbidden();
        $this->delete(route('attachments.destroy', $a))->assertForbidden();

        // المدير يحذف: يُحذف الملف ويُسجل في التدقيق
        $this->actingAs($admin)->delete(route('attachments.destroy', $a))->assertRedirect();
        Storage::disk('local')->assertMissing($a->path);
        $this->assertDatabaseMissing('attachments', ['id' => $a->id]);
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'attachment.delete')->count());
        $this->assertSame(3, \App\Models\AuditLog::where('action', 'attachment.add')->count());
    }

    public function test_limits_and_unknown_type(): void
    {
        $this->actingAs(User::where('username', 'admin')->first());
        $v = Voucher::first();
        $this->postJson(route('attachments.store', ['sales', $v->id]), ['files' => [$this->photo(100, 100)]])->assertNotFound();
        for ($i = 0; $i < Attachment::MAX_PER_DOCUMENT; $i++) {
            Attachment::create(['attachable_type' => Voucher::class, 'attachable_id' => $v->id, 'path' => "attachments/x{$i}.jpg", 'mime' => 'image/jpeg', 'size' => 1]);
        }
        $this->postJson(route('attachments.store', ['voucher', $v->id]), ['files' => [$this->photo(100, 100)]])->assertStatus(422)->assertJsonFragment(['message' => 'الحد الأقصى 10 مرفقات للمستند الواحد.']);
    }
}
