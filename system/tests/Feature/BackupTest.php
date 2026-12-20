<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_status_and_downloads_verified_copy(): void
    {
        $this->seed(BaseSeeder::class);
        $admin = User::create(['name' => 'م', 'username' => 'adm', 'password' => 'secret1', 'role_id' => Role::where('key', 'admin')->value('id')]);
        $this->actingAs($admin);
        @unlink(storage_path('app/backup-status.json'));
        $this->get(route('backup.index'))->assertOk()->assertSee('لم تُسجَّل نسخة ليلية بعد');

        // حالة من سكربت الخادم: قديمة = تحذير
        file_put_contents(storage_path('app/backup-status.json'), json_encode(['status' => 'ok', 'at' => now()->subDays(3)->format('Y-m-d H:i:s'), 'file' => 'x.tar.gz', 'size' => '1M', 'message' => 'تمت']));
        $this->get(route('backup.index'))->assertOk()->assertSee('أقدم من يومين');
        file_put_contents(storage_path('app/backup-status.json'), json_encode(['status' => 'ok', 'at' => now()->format('Y-m-d H:i:s'), 'file' => 'x.tar.gz', 'size' => '1M', 'message' => 'تمت النسخة']));
        $this->get(route('backup.index'))->assertOk()->assertSee('تمت النسخة');
        @unlink(storage_path('app/backup-status.json'));

        $this->post(route('backup.download'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        if (\DB::connection()->getDriverName() === 'sqlite' && \DB::connection()->getDatabaseName() !== ':memory:') {
            $res = $this->post(route('backup.download'), ['current_password' => 'secret1']);
            $res->assertOk();
            $this->assertStringContainsString('raseen-', $res->headers->get('content-disposition'));
        }

        // غير المدير ممنوع
        $acc = User::create(['name' => 'ح', 'username' => 'acc', 'password' => 'secret1', 'role_id' => Role::where('key', 'accountant')->value('id')]);
        $this->actingAs($acc)->get(route('backup.index'))->assertForbidden();
        $this->actingAs($acc)->post(route('backup.download'), ['current_password' => 'secret1'])->assertForbidden();
    }
}
