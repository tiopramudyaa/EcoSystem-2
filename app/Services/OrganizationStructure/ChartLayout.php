<?php

namespace App\Services\OrganizationStructure;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChartLayout
{
    public const MAX_OFFSET = 12000;

    public function read(string $department, Collection $cards): array
    {
        $row = $this->query($department)->first();
        $state = $row ? (array) json_decode($row->state, true, 512, JSON_THROW_ON_ERROR) : [];

        return [
            'version' => $row ? (int) $row->version : 0,
            'state' => $this->normalize($state, $cards, false),
        ];
    }

    public function save(string $department, int $version, array $state, Collection $cards): bool
    {
        $values = [
            'state' => json_encode($this->normalize($state, $cards, true), JSON_THROW_ON_ERROR),
            'version' => $version + 1,
            'updated_at' => now(),
        ];

        if ($version === 0) {
            return DB::table('organization_chart_layouts')->insertOrIgnore($values + [
                'scope_key' => $this->key($department),
            ]) === 1;
        }

        return $this->query($department)->where('version', $version)->update($values) === 1;
    }

    private function key(string $department): string
    {
        return hash('sha256', $department);
    }

    private function query(string $department)
    {
        return DB::table('organization_chart_layouts')->where('scope_key', $this->key($department));
    }

    private function normalize(array $state, Collection $cards, bool $strict): array
    {
        $systems = [];
        foreach ($cards as $id => $card) {
            if ($card['manager'] && $cards->has($card['manager'])) {
                $systems[$this->pairKey($id, $card['manager'])] = true;
            }
        }

        $offsets = [];
        $hidden = array_values(array_unique(array_filter($state['hiddenSystemKeys'] ?? [], fn ($key) => isset($systems[$key]))));
        $relations = [];
        foreach ($state['offsets'] ?? [] as $id => $offset) {
            if ($cards->has($id) && abs($offset['x']) <= self::MAX_OFFSET) {
                $offsets[$id] = ['x' => (float) $offset['x']];
            }
        }
        foreach ($state['customRelations'] ?? [] as $relation) {
            $from = (int) $relation['from'];
            $to = (int) $relation['to'];
            $key = $this->pairKey($from, $to);
            if ($from !== $to && $cards->has($from) && $cards->has($to) &&
                (!isset($systems[$key]) || in_array($key, $hidden, true))) {
                $relations[$key] ??= ['from' => (string) $from, 'to' => (string) $to];
            }
        }
        $visibleSystems = array_diff_key($systems, array_fill_keys($hidden, true));
        $dashed = array_values(array_unique(array_filter($state['dashedKeys'] ?? [],
            fn ($key) => isset($visibleSystems[$key]) || isset($relations[$key]))));

        if ($strict && (
            count($offsets) !== count($state['offsets']) ||
            count($hidden) !== count($state['hiddenSystemKeys']) ||
            count($relations) !== count($state['customRelations']) ||
            count($dashed) !== count($state['dashedKeys'])
        )) {
            throw ValidationException::withMessages(['state' => 'Tata letak berisi kartu atau garis yang tidak valid. Muat ulang bagan.']);
        }

        return [
            'offsets' => (object) $offsets,
            'customRelations' => array_values($relations),
            'hiddenSystemKeys' => $hidden,
            'dashedKeys' => $dashed,
        ];
    }

    private function pairKey(int $from, int $to): string
    {
        $ids = [(string) $from, (string) $to];
        sort($ids, SORT_STRING);

        return implode(':', $ids);
    }
}
