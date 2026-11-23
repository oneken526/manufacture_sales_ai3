<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 倉庫の区分（warehouses.warehouse_type。004a design.html S6 / D10）。
 *
 * 不良品の倉庫は、返品で戻った不良品・倉庫で見つかった不良品を、数を持ったまま置いておく場所。
 * 入庫の倉庫に選べず、004b の出荷倉庫・引当の対象にもならない。
 */
enum WarehouseType: int
{
    use HasOptions;

    case Normal = 1;
    case Defective = 2;

    public function label(): string
    {
        return match ($this) {
            self::Normal => '通常',
            self::Defective => '不良品',
        };
    }
}
