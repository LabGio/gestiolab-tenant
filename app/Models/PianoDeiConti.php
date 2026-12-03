<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PianoDeiConti extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'piani_dei_conti';

    protected $fillable = [
        'tenant_id',
        'company_setting_id',
        'name',
        'code',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function companySetting(): BelongsTo
    {
        return $this->belongsTo(CompanySetting::class);
    }

    public function conti(): HasMany
    {
        return $this->hasMany(Conto::class, 'piano_dei_conti_id');
    }

    public static function defaultFor(?CompanySetting $company): self
    {
        if ($company) {
            app(\App\Services\TenantContext::class)->assertTenant((int) $company->tenant_id);
        }
        $query = static::query()->where('is_default', true)->where('is_active', true);

        if ($company?->id) {
            $query->where(function ($q) use ($company) {
                $q->where('company_setting_id', $company->id)->orWhereNull('company_setting_id');
            });
        }

        return $query->orderByDesc('company_setting_id')->firstOrCreate([
            'company_setting_id' => $company?->id,
            'name' => 'Piano dei conti (base)',
        ], [
            'code' => 'BASE',
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
