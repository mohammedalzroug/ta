<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * النسخة التجريبية: البيانات الأساسية + بيانات وهمية.
     * على السيرفر الحقيقي: php artisan db:seed --class=BaseSeeder
     */
    public function run(): void
    {
        $this->call(BaseSeeder::class);
        $this->call(DemoSeeder::class);
    }
}
