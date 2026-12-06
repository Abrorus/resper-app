<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Menu extends Model
{
    protected $fillable = ['name', 'category', 'price'];

    public function ingredients(): BelongsToMany
    {
        return $this->belongsToMany(Inventory::class, 'menu_ingredients')
            ->withPivot('quantity')
            ->withTimestamps();
    }
}
