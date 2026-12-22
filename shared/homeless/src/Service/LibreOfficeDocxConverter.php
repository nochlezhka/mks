<?php
// SPDX-License-Identifier: BSD-3-Clause

declare(strict_types=1);

namespace App\Service;

use Mnvx\Lowrapper\Converter;
use Mnvx\Lowrapper\DocumentType;
use Mnvx\Lowrapper\Format;
use Mnvx\Lowrapper\LowrapperException;
use Mnvx\Lowrapper\LowrapperParameters;

final class LibreOfficeDocxConverter implements DocxConverterInterface
{
    /**
     * @throws LowrapperException
     */
    public function convert(string $html): string
    {
        // Two passes (HTML -> DOCX, then DOCX -> DOCX), as the controller always did
        $converter = new Converter();
        $parameters = (new LowrapperParameters())
            ->setInputData($html)
            ->setDocumentType(DocumentType::WRITER)
            ->setOutputFormat(Format::TEXT_DOCX)
        ;
        $docx = $converter->convert($parameters);

        $converter = new Converter();
        $parameters = (new LowrapperParameters())
            ->setInputData($docx)
            ->setOutputFormat(Format::TEXT_DOCX)
        ;

        return $converter->convert($parameters);
    }
}
