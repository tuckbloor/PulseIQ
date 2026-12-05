<?php

namespace App\Models;

use Database\Factories\QualityAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['tag', 'name', 'location', 'serial_number', 'description'])]
class QualityAsset extends Model
{
    /** @use HasFactory<QualityAssetFactory> */
    use HasFactory;

    /** @return HasMany<AssetService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(AssetService::class);
    }

    /** @return HasOne<AssetService, $this> */
    public function latestCalibration(): HasOne
    {
        return $this->latestResult('calibration', __FUNCTION__);
    }

    /** @return HasOne<AssetService, $this> */
    public function latestInspection(): HasOne
    {
        return $this->latestResult('inspection', __FUNCTION__);
    }

    /** @return HasOne<AssetService, $this> */
    public function latestMaintenance(): HasOne
    {
        return $this->latestResult('maintenance', __FUNCTION__);
    }

    /** @return HasOne<AssetService, $this> */
    private function latestResult(string $type, string $relation): HasOne
    {
        return $this->hasOne(AssetService::class)->ofMany(
            ['completed_at' => 'max', 'id' => 'max'],
            fn (Builder $query) => $query->where('type', $type)->whereNotNull('completed_at'),
            $relation,
        );
    }

    public function onHold(): bool
    {
        return $this->latestCalibration?->outcome === 'failed'
            || $this->latestInspection?->outcome === 'failed'
            || $this->latestMaintenance?->outcome === 'failed';
    }
}
