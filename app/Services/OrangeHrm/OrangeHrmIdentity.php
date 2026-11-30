<?php

namespace App\Services\OrangeHrm;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class OrangeHrmIdentity
{
    public function plan(array $source, Collection $links, array $decisions): array
    {
        $local = DB::table('employee as e')->leftJoin('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->get(['e.employee_id', 'e.eci', 'b.first_name', 'b.last_name', 'b.nick_name', 'b.employee_type'])->keyBy('employee_id');
        $emails = DB::table('auth_users')->whereNotNull('employee_id')->whereNotNull('email')
            ->get(['employee_id', 'email'])->groupBy(fn ($row) => $this->code($row->email));
        $byEci = $local->groupBy(fn ($row) => $this->code($row->eci));
        $byName = $local->groupBy(fn ($row) => $this->name($row->first_name.' '.$row->last_name));
        $sourceCodes = [];
        $mappedIds = $links->pluck('employee_id')->flip();
        $matches = [];
        $issues = [];
        $used = [];

        if ($source === []) {
            throw new RuntimeException('OrangeHRM returned an empty employee list.');
        }

        foreach ($source as $number => $row) {
            $eci = $this->code($row['employee_id']);
            if ($eci === '' || isset($sourceCodes[$eci]) || trim((string) $row['emp_firstname']) === '') {
                throw new RuntimeException('OrangeHRM contains a blank or duplicate employee identity.');
            }
            $sourceCodes[$eci] = $number;
        }

        foreach ($decisions as $number => $id) {
            if (!isset($source[$number]) || ($id !== null && (!is_int($id) || !$local->has($id)))) {
                throw new RuntimeException('The reconciliation file contains an invalid employee reference.');
            }
        }

        foreach ($source as $number => $row) {
            $exact = $byEci->get($this->code($row['employee_id']), collect());
            $link = $links->get($number);
            $explicit = array_key_exists($number, $decisions);
            $id = $link?->employee_id ?? ($explicit ? $decisions[$number] : $exact->first()?->employee_id);
            $email = $this->code($row['emp_work_email']);
            $names = array_unique(array_filter([
                $this->name($row['emp_firstname'].' '.$row['emp_lastname']),
                $this->name($row['emp_firstname'].' '.$row['emp_middle_name'].' '.$row['emp_lastname']),
            ]));
            $candidates = collect();
            foreach ($names as $name) {
                $candidates = $candidates->concat($byName->get($name, collect())->pluck('employee_id'));
            }
            if ($email !== '') {
                $candidates = $candidates->concat($emails->get($email, collect())->pluck('employee_id'));
            }
            $candidates = $candidates->unique()->filter(function ($candidate) use ($id, $local, $sourceCodes, $mappedIds) {
                return (int) $candidate !== (int) $id
                    && !$mappedIds->has($candidate)
                    && !isset($sourceCodes[$this->code($local[$candidate]->eci)]);
            })->values();

            $collision = $exact->contains(fn ($owner) => (int) $owner->employee_id !== (int) $id)
                || ($link && $explicit && (int) $link->employee_id !== (int) $decisions[$number])
                || ($id !== null && (isset($used[$id]) || (!$link && $mappedIds->has($id))
                    || $local[$id]->employee_type === 'External'));

            if ($collision || (!$link && !$explicit && $candidates->isNotEmpty())) {
                $issues[$number] = [
                    'emp_number' => $number,
                    'source_eci' => $row['employee_id'],
                    'source_name' => implode(' ', array_filter([$row['emp_firstname'], $row['emp_middle_name'], $row['emp_lastname']])),
                    'candidates' => $candidates->concat($exact->pluck('employee_id'))->when($id !== null, fn ($ids) => $ids->push($id))
                        ->unique()->map(fn ($candidate) => [
                            'employee_id' => (int) $candidate,
                            'eci' => $local[$candidate]->eci,
                            'name' => trim($local[$candidate]->first_name.' '.$local[$candidate]->last_name),
                        ])->values()->all(),
                ];
            }

            $matches[$number] = $id === null ? null : (int) $id;
            if ($id !== null) {
                $used[$id] = true;
            }
        }

        return [$matches, $issues, $local];
    }

    public function code(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    private function name(string $value): string
    {
        return mb_strtolower(preg_replace('/[^\pL\pN]+/u', '', $value) ?? '');
    }
}
