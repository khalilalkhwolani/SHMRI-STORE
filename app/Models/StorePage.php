<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorePage extends Model
{
    protected $fillable = ['title', 'slug', 'body', 'is_published', 'meta_title', 'meta_description'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
