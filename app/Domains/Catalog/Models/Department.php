<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Catalog\Models\Category;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['name', 'slug', 'active'];

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }
}
