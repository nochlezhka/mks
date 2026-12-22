<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Util;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Value binder for spreadsheets built from user data.
 *
 * The default binder turns every string that starts with "=" into a formula.
 * Report cells contain text typed by staff (comments, names), so such a string
 * would become a formula that runs when the report is opened in Excel or LibreOffice.
 * This binder keeps it as plain text; everything else is bound as usual.
 */
final class NoFormulaValueBinder extends DefaultValueBinder
{
    public static function dataTypeForValue($value)
    {
        $dataType = parent::dataTypeForValue($value);

        return $dataType === DataType::TYPE_FORMULA ? DataType::TYPE_STRING : $dataType;
    }
}
