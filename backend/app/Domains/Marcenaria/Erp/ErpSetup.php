<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Marcenaria\Models\Branch;
use App\Domains\Marcenaria\Models\Warehouse;

/** Estrutura mínima de toda marcenaria no ERP (ADR-073): Matriz e Depósito principal. Idempotente. */
final class ErpSetup
{
    /** @return array{branch: Branch, warehouse: Warehouse} */
    public static function defaults(int $workshopId): array
    {
        $branch = Branch::where('workshop_id', $workshopId)->where('is_main', true)->first()
            ?? Branch::firstOrCreate(['workshop_id' => $workshopId, 'code' => 'MAT'], ['name' => 'Matriz', 'is_main' => true, 'active' => true]);
        $warehouse = Warehouse::where('workshop_id', $workshopId)->where('is_default', true)->first()
            ?? Warehouse::firstOrCreate(['workshop_id' => $workshopId, 'code' => 'DEP'], ['branch_id' => $branch->id, 'name' => 'Depósito principal', 'kind' => 'general', 'is_default' => true, 'active' => true]);

        return ['branch' => $branch, 'warehouse' => $warehouse];
    }

    public static function defaultWarehouseId(int $workshopId): int
    {
        return (int) self::defaults($workshopId)['warehouse']->id;
    }
}
