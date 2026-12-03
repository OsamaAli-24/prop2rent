<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Unit extends Model
{
    protected $fillable = ['name', 'name_key'];

    public static function keyFor(string $name): string
    {
        return Str::lower(trim($name));
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }
}
