# Philippine location data

`philippine-locations.json` contains the July 2025 Philippine Standard Geographic Code
(PSGC) master list of regions, provinces, cities, municipalities, sub-municipalities and
barangays.

- Source data: Philippine Statistics Authority PSGC 2025 release.
- Distribution format: [bendlikeabamboo/barangay](https://github.com/bendlikeabamboo/barangay)
  (`barangay/data/barangay_flat.json`), MIT licensed.
- Only the fields needed by the address picker are kept: `id`, `name`, `type`, `parent`.

Seed the table with:

```bash
php artisan db:seed --class=PhilippineLocationSeeder
```
