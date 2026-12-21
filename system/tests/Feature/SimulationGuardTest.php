<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المحاكاة تمسح كل البيانات: ممنوعة على الخادم الحقيقي وبعد بدء العمل الرسمي */
class SimulationGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_simulation_refuses_in_production(): void
    {
        User::create(['name' => 'حقيقي', 'username' => 'real', 'password' => 'x']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->artisan('shop:simulate', ['--force' => true])->expectsOutputToContain('ممنوع')->assertFailed();
        $this->assertSame(1, User::where('username', 'real')->count()); // البيانات باقية
    }

    public function test_simulation_refuses_after_official_start(): void
    {
        $lock = storage_path('app/official.lock');
        $had = file_exists($lock);
        $had || file_put_contents($lock, 'test');
        try {
            User::create(['name' => 'حقيقي', 'username' => 'real', 'password' => 'x']);
            $this->artisan('shop:simulate', ['--force' => true])->expectsOutputToContain('ممنوع')->assertFailed();
            $this->assertSame(1, User::where('username', 'real')->count());
        } finally {
            $had || @unlink($lock);
        }
    }
}
