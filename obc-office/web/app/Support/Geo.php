<?php

namespace App\Support;

use App\Models\Block;
use App\Models\District;
use Illuminate\Validation\ValidationException;

/** Consistency rules for State → District → Block fields (any prefix, e.g. "current_"). */
class Geo
{
    public static function rules(string $prefix = '', bool $withBlock = true, bool $withState = true): array
    {
        return array_filter([
            $prefix.'state_id' => $withState ? 'nullable|integer|exists:states,id' : null,
            $prefix.'district_id' => 'nullable|integer|exists:districts,id',
            $prefix.'block_id' => $withBlock ? 'nullable|integer|exists:blocks,id' : null,
        ]);
    }

    /** Fill the state from the district if missing, and reject a district / block that is not inside its parent. */
    public static function check(array $data, string $prefix = ''): array
    {
        [$s, $d, $b] = [$prefix.'state_id', $prefix.'district_id', $prefix.'block_id'];
        if (! empty($data[$d])) {
            $stateOfDistrict = District::whereKey($data[$d])->value('state_id');
            if (empty($data[$s])) {
                $data[$s] = $stateOfDistrict;
            } elseif ((int) $data[$s] !== (int) $stateOfDistrict) {
                throw ValidationException::withMessages([$d => 'District does not belong to the selected state.']);
            }
        }
        if (! empty($data[$b])) {
            if (empty($data[$d]) || (int) Block::whereKey($data[$b])->value('district_id') !== (int) $data[$d]) {
                throw ValidationException::withMessages([$b => 'Block does not belong to the selected district.']);
            }
        }

        return $data;
    }
}
