<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvSupplier extends Model
{
    protected $table = 'inv_suppliers';

    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'address', 'ntn', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(InvPurchaseOrder::class, 'supplier_id');
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

return $q->where(fn ($x) => $x->where('name', 'like', "%{$term}%")->orWhere('contact_person', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"));
    }
}
