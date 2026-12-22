<?php

namespace App\Services\Order;

use App\Models\ExploreArea;
use App\Models\ExploreRegion;
use Illuminate\Validation\ValidationException;

/**
 * Hitung harga Joki Explore Map.
 *
 * Mode area: harga tetap per daerah, pengguna cukup memilih daerah tanpa mengisi progres.
 * Daerah dengan progres di atas 60% seharusnya memakai mode percent, admin memeriksanya saat menyetujui.
 * Mode percent: harga per persen dikali sisa sampai 100%, untuk progres berapa pun.
 */
class ExplorePricing
{
    public const MAX_AREA_PROGRESS = 60;

    public const MODES = ['area', 'percent'];

    /**
     * @param  array<int, array{area_id: int|string, progress?: int|string|null}>  $items
     * @return array{items: list<array{area: ExploreArea, progress: int|null, price: int}>, total: int}
     */
    public function quote(ExploreRegion $region, string $mode, array $items): array
    {
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['mode' => 'Jenis joki tidak valid']);
        }

        $areas = $region->areas()->where('is_active', true)->get()->keyBy('id');
        $seen = [];
        $lines = [];
        $total = 0;

        foreach (array_values($items) as $i => $item) {
            $areaId = (int) ($item['area_id'] ?? 0);
            $rawProgress = $item['progress'] ?? null;
            $progress = $mode === 'area' ? null : ($rawProgress === null || $rawProgress === '' ? -1 : (int) $rawProgress);
            $area = $areas->get($areaId);

            if (! $area) {
                throw ValidationException::withMessages(["items.$i.area_id" => 'Daerah tidak tersedia di wilayah ini']);
            }
            if (isset($seen[$areaId])) {
                throw ValidationException::withMessages(["items.$i.area_id" => "Daerah {$area->name} dipilih dua kali"]);
            }
            if ($mode === 'percent' && ($progress < 0 || $progress > 99)) {
                throw ValidationException::withMessages(["items.$i.progress" => "Progres sekarang {$area->name} harus 0 sampai 99%"]);
            }

            $price = $mode === 'area'
                ? (int) $region->price_per_area
                : (100 - $progress) * (int) $region->price_per_percent;

            $seen[$areaId] = true;
            $lines[] = ['area' => $area, 'progress' => $progress, 'price' => $price];
            $total += $price;
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu daerah']);
        }

        return ['items' => $lines, 'total' => $total];
    }

    /**
     * Perkiraan jam pengerjaan, bisa diubah admin saat menyetujui.
     *
     * @param  list<array{progress: int|null}>  $lines
     */
    public function estimateHours(string $mode, array $lines): int
    {
        if ($mode === 'area') {
            return max(6, count($lines) * 12);
        }

        $percent = array_sum(array_map(fn (array $line): int => 100 - (int) $line['progress'], $lines));

        return max(3, (int) ceil($percent / 5));
    }

    public function serviceName(ExploreRegion $region, string $mode): string
    {
        return 'Explore '.$region->name.($mode === 'area' ? ' (Per Daerah)' : ' (Per Persen)');
    }
}
