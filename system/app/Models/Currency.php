<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    public const BASE = 'LYD';

    public const USD = 'USD';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['code', 'name', 'symbol', 'decimals', 'is_base'];

    protected $casts = ['is_base' => 'boolean'];
}
