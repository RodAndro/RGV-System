<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhilippineLocation extends Model
{
    protected $table = 'ph_locations';

    public const TYPE_REGION = 'region';

    public const TYPE_PROVINCE = 'province';

    public const TYPE_MUNICIPALITY = 'municipality';

    public const TYPE_COMPONENT_CITY = 'component_city';

    public const TYPE_HIGHLY_URBANIZED_CITY = 'highly_urbanized_city';

    public const TYPE_INDEPENDENT_COMPONENT_CITY = 'independent_component_city';

    public const TYPE_SUBMUNICIPALITY = 'submunicipality';

    public const TYPE_BARANGAY = 'barangay';

    public const TYPE_SPECIAL_GEOGRAPHIC_AREA = 'special_geographic_area';

    /**
     * Types that a user can select as a city or municipality.
     *
     * @var array<int, string>
     */
    public const CITY_TYPES = [
        self::TYPE_MUNICIPALITY,
        self::TYPE_COMPONENT_CITY,
        self::TYPE_HIGHLY_URBANIZED_CITY,
        self::TYPE_INDEPENDENT_COMPONENT_CITY,
    ];

    protected $fillable = [
        'psgc_id',
        'name',
        'type',
        'parent_psgc_id',
        'region_psgc_id',
        'province_psgc_id',
        'city_psgc_id',
        'postal_code',
    ];

    public function scopeRegions($query)
    {
        return $query->where('type', self::TYPE_REGION);
    }

    public function scopeProvinces($query)
    {
        return $query->where('type', self::TYPE_PROVINCE);
    }

    public function scopeCities($query)
    {
        return $query->whereIn('type', self::CITY_TYPES);
    }

    public function scopeBarangays($query)
    {
        return $query->where('type', self::TYPE_BARANGAY);
    }
}
