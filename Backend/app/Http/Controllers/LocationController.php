<?php

namespace App\Http\Controllers;

use App\Models\PhilippineLocation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class LocationController extends Controller
{
    public function regions(Request $request): JsonResponse
    {
        return $this->respond(
            PhilippineLocation::query()->regions(),
            $request,
            50
        );
    }

    public function provinces(Request $request): JsonResponse
    {
        $regionCode = trim((string) $request->query('region_code', ''));

        if ($regionCode === '') {
            return response()->json(['data' => []]);
        }

        return $this->respond(
            PhilippineLocation::query()
                ->provinces()
                ->where('region_psgc_id', $regionCode),
            $request,
            100
        );
    }

    public function cities(Request $request): JsonResponse
    {
        $regionCode = trim((string) $request->query('region_code', ''));

        if ($regionCode === '') {
            return response()->json(['data' => []]);
        }

        $provinceCode = trim((string) $request->query('province_code', ''));

        $query = PhilippineLocation::query()
            ->cities()
            ->where('region_psgc_id', $regionCode)
            ->when($provinceCode !== '', function (Builder $builder) use ($provinceCode) {
                $builder->where(function (Builder $inner) use ($provinceCode) {
                    $inner->where('province_psgc_id', $provinceCode)
                        ->orWhereNull('province_psgc_id');
                });
            });

        return $this->respond($query, $request, 100, true);
    }

    public function barangays(Request $request): JsonResponse
    {
        $cityCode = trim((string) $request->query('city_code', ''));

        if ($cityCode === '') {
            return response()->json(['data' => []]);
        }

        return $this->respond(
            PhilippineLocation::query()
                ->barangays()
                ->where('city_psgc_id', $cityCode),
            $request,
            100
        );
    }

    private function respond(Builder $query, Request $request, int $limit, bool $withParents = false): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '') {
            $query->where('name', 'like', '%'.$search.'%')
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$search.'%']);
        }

        $locations = $query->orderBy('name')->limit($limit)->get();

        $parentNames = $withParents ? $this->parentNames($locations) : collect();

        $data = $locations->map(function (PhilippineLocation $location) use ($withParents, $parentNames) {
            $option = [
                'code' => $location->psgc_id,
                'name' => $location->name,
                'type' => $location->type,
                'postal_code' => $location->postal_code,
            ];

            if ($withParents) {
                $option['province_code'] = $location->province_psgc_id;
                $option['province_name'] = $location->province_psgc_id ? ($parentNames[$location->province_psgc_id] ?? null) : null;
                $option['region_code'] = $location->region_psgc_id;
                $option['region_name'] = $location->region_psgc_id ? ($parentNames[$location->region_psgc_id] ?? null) : null;
            }

            return $option;
        })->all();

        return response()->json(['data' => $data]);
    }

    /**
     * @param  Collection<int, PhilippineLocation>  $locations
     * @return Collection<string, string>
     */
    private function parentNames(Collection $locations): Collection
    {
        $codes = $locations
            ->flatMap(fn (PhilippineLocation $location) => [$location->province_psgc_id, $location->region_psgc_id])
            ->filter()
            ->unique()
            ->values();

        if ($codes->isEmpty()) {
            return collect();
        }

        return PhilippineLocation::query()
            ->whereIn('psgc_id', $codes->all())
            ->pluck('name', 'psgc_id');
    }
}
