<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * فحص شامل: كل شاشة GET في المنظومة تُفتح دون خطأ 500 على بيانات تجريبية كاملة،
 * للمدير (200) وللمحاسب والكاشير (200 أو 403 فقط)، ومع التصدير Excel/PDF للشاشات القابلة للتصدير.
 */
class AllScreensSmokeTest extends TestCase
{
    use RefreshDatabase;

    /** قيم المعاملات النصية في المسارات */
    private const STRING_PARAMS = [
        'kind' => ['sales.create' => 'pos', 'purchases.create' => 'local'],
        'type' => ['stock-docs.create' => 'damage', 'vouchers.create' => 'payment'],
    ];

    private function urls(string $method = 'GET'): array
    {
        $urls = [];
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName();
            if (! in_array($method, $route->methods(), true) || ! $name || str_starts_with($route->uri(), 'api/')
                || str_starts_with($route->uri(), '_') || str_starts_with($route->uri(), 'up') || str_starts_with($route->uri(), 'storage')
                || in_array($name, ['login', 'sales.offline-data', 'offline.data'], true) || str_contains($name, 'template')) {
                continue;
            }
            $params = [];
            foreach ($route->parameterNames() as $p) {
                $value = self::STRING_PARAMS[$p][$name] ?? null;
                if ($value === null) {
                    $value = $this->idFor($route, $p);
                }
                if ($value === null) {
                    continue 2;
                }
                $params[$p] = $value;
            }
            $urls[$name] = route($name, $params);
        }

        return $urls;
    }

    /** أول سجل من نوع المعامل (من توقيع دالة الكنترولر) */
    private function idFor($route, string $param): ?int
    {
        $action = $route->getActionName();
        if (! str_contains($action, '@')) {
            [$class, $method] = [$action, '__invoke'];
        } else {
            [$class, $method] = explode('@', $action);
        }
        if (! method_exists($class, $method)) {
            return null;
        }
        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $rp) {
            $type = $rp->getType()?->getName();
            if ($rp->getName() === $param && $type && is_subclass_of($type, \Illuminate\Database\Eloquent\Model::class)) {
                return $type::query()->orderBy('id')->value('id');
            }
        }

        return null;
    }

    private function user(string $role): User
    {
        return User::create(['name' => $role, 'username' => 'smoke_'.$role, 'password' => 'x', 'role_id' => Role::where('key', $role)->value('id'),
            'branch_id' => \App\Models\Branch::value('id')]);
    }

    public function test_every_screen_opens_for_every_role_and_exports(): void
    {
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $urls = $this->urls();
        $this->assertGreaterThan(120, count($urls));

        $errors = [];
        $opened = [];
        foreach (['admin', 'accountant', 'cashier', 'purchaser', 'technician'] as $role) {
            $this->actingAs($this->user($role));
            foreach ($urls as $name => $url) {
                $status = $this->get($url)->baseResponse->getStatusCode();
                if (getenv('SMOKE_DUMP') && $status === 200 && $role !== 'admin') {
                    fwrite(STDERR, "{$role} OK {$name}\n");
                }
                if ($role === 'admin' && $status === 200) {
                    $opened[$name] = $url;
                }
                // 404 للمدير: شاشات تحتاج مستنداً من نوع معين (استلام فاتورة استيراد، البحث برقم فاتورة)
                $ok = $role === 'admin' ? in_array($status, [200, 302, 404], true) : in_array($status, [200, 302, 403, 404], true);
                if (! $ok) {
                    $errors[] = "{$role} {$name} {$url} → {$status}";
                }
            }
        }
        // التصدير للمدير
        $this->actingAs(User::where('username', 'smoke_admin')->first());
        $exportable = collect(config('export.routes'));
        $this->assertGreaterThan(120, count($opened));
        foreach ($opened as $name => $url) {
            if (! $exportable->contains(fn ($p) => \Illuminate\Support\Str::is($p, $name))) {
                continue;
            }
            foreach (['xlsx', 'pdf'] as $fmt) {
                $status = $this->get($url.(str_contains($url, '?') ? '&' : '?').'export='.$fmt)->baseResponse->getStatusCode();
                if ($status !== 200) {
                    $errors[] = "export {$fmt} {$name} → {$status}";
                }
            }
        }
        $this->assertSame([], $errors, implode("\n", $errors));
    }

    /** كل نموذج حفظ/ترحيل يُرسل فارغاً: رسالة تحقق (302/422) أو منع (403/404) — وليس خطأ خادم 500 */
    public function test_every_form_submitted_empty_gives_a_message_not_a_server_error(): void
    {
        $this->seed(BaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $errors = [];
        $count = 0;
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            foreach ($this->urls($method) as $name => $url) {
                if (in_array($name, ['logout', 'data-reset.store'], true)) {
                    continue;
                }
                $count++;
                $this->actingAs(User::where('username', 'smoke_admin')->first() ?? $this->user('admin'));
                $res = $this->call($method, $url, [], [], [], ['HTTP_REFERER' => url('/')]);
                $status = $res->baseResponse->getStatusCode();
                if ($status >= 500) {
                    $msg = $res->exception ? get_class($res->exception).': '.mb_substr($res->exception->getMessage(), 0, 160) : '';
                    $errors[] = "{$method} {$name} → {$status} {$msg}";
                }
            }
        }
        $this->assertGreaterThan(80, $count);
        $this->assertSame([], $errors, implode("\n", $errors));
    }
}
