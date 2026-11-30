<?php

namespace Database\Seeders;

use App\Models\PhilippineLocation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeds the July 2025 PSGC master list (regions, provinces,
 * cities/municipalities, sub-municipalities and barangays).
 *
 * Source: Philippine Statistics Authority PSGC release, distributed as JSON by
 * https://github.com/bendlikeabamboo/barangay (MIT). Only the fields needed for
 * address selection are kept in database/data/philippine-locations.json.
 */
class PhilippineLocationSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/philippine-locations.json');

        if (! is_file($path)) {
            throw new RuntimeException('PSGC location data was not found at '.$path);
        }

        $entries = json_decode((string) file_get_contents($path), true);

        if (! is_array($entries)) {
            throw new RuntimeException('PSGC location data is not valid JSON.');
        }

        $byId = [];

        foreach ($entries as $entry) {
            $byId[(string) $entry['id']] = [
                'id' => (string) $entry['id'],
                'name' => trim((string) $entry['name']),
                'type' => (string) $entry['type'],
                'parent' => (string) ($entry['parent'] ?? ''),
            ];
        }

        $memo = [];
        $now = now();
        $rows = [];

        $resolve = function (string $id) use (&$resolve, &$byId, &$memo): array {
            if (isset($memo[$id])) {
                return $memo[$id];
            }

            $entry = $byId[$id] ?? null;
            $base = ['region' => null, 'province' => null, 'city' => null];

            if ($entry === null) {
                return $memo[$id] = $base;
            }

            $type = $entry['type'];
            $parent = $entry['parent'] !== '' ? $entry['parent'] : null;

            if ($type === PhilippineLocation::TYPE_REGION) {
                $base['region'] = $id;
            } elseif ($type === PhilippineLocation::TYPE_PROVINCE) {
                $base['province'] = $id;
                $base['region'] = $parent !== null ? ($resolve($parent)['region'] ?? null) : null;
            } elseif (in_array($type, PhilippineLocation::CITY_TYPES, true)) {
                $base['city'] = $id;
                if ($parent !== null) {
                    $parentData = $resolve($parent);
                    $base['region'] = $parentData['region'];
                    $base['province'] = $parentData['province'];
                }
            } elseif ($type === PhilippineLocation::TYPE_BARANGAY || $type === PhilippineLocation::TYPE_SUBMUNICIPALITY) {
                $base = $parent !== null ? $resolve($parent) : $base;
            } elseif ($type === PhilippineLocation::TYPE_SPECIAL_GEOGRAPHIC_AREA) {
                $base['region'] = $parent !== null ? ($resolve($parent)['region'] ?? null) : null;
            }

            return $memo[$id] = $base;
        };

        foreach ($byId as $id => $entry) {
            $ancestors = $resolve($id);

            $rows[] = [
                'psgc_id' => $id,
                'name' => $entry['name'],
                'type' => $entry['type'],
                'parent_psgc_id' => $entry['parent'] !== '' ? $entry['parent'] : null,
                'region_psgc_id' => $ancestors['region'],
                'province_psgc_id' => $ancestors['province'],
                'city_psgc_id' => $ancestors['city'],
                'postal_code' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($rows) === 1000) {
                $this->upsert($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            $this->upsert($rows);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function upsert(array $rows): void
    {
        DB::table('ph_locations')->upsert(
            $rows,
            ['psgc_id'],
            ['name', 'type', 'parent_psgc_id', 'region_psgc_id', 'province_psgc_id', 'city_psgc_id', 'postal_code', 'updated_at']
        );
    }
}
