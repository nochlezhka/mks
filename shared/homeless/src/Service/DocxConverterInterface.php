<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Service;

/**
 * Turns the HTML of a certificate, contract or generated document into a Word file
 */
interface DocxConverterInterface
{
    public function convert(string $html): string;
}
