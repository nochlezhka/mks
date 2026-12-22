<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Tests\Double;

use App\Service\DocxConverterInterface;

/**
 * Used instead of LibreOffice in the test environment (config/services_test.php):
 * the "Word file" is the HTML itself, so a test can check what went into the document.
 * The real conversion is checked by LibreOfficeDocxConverterTest.
 */
final class HtmlPassThroughDocxConverter implements DocxConverterInterface
{
    public function convert(string $html): string
    {
        return $html;
    }
}
