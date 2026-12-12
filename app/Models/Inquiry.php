<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inquiry extends Model
{
    protected $fillable = ['product_id', 'name', 'phone', 'email', 'quantity', 'message', 'status', 'internal_note', 'is_presentation'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'is_presentation' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
