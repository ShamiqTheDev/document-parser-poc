<?php

declare(strict_types=1);

require_once __DIR__ . '/../../vendor/autoload.php';

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\IOFactory;

$word = new PhpWord();

$word->addTitleStyle(1, ['bold' => true, 'size' => 16]);
$word->addParagraphStyle('Body', ['spaceAfter' => 100]);

$section = $word->addSection();

$section->addTitle('SUBCONTRACT ORDER', 1);
$section->addTextBreak(1);

$section->addText('Order Reference: ABC-2026-001', null, 'Body');
$section->addText('Project: Skyline Tower Development', null, 'Body');
$section->addText('Main Contractor: ABC Construction Ltd', null, 'Body');
$section->addText('Subcontractor: XYZ Services Limited', null, 'Body');

$section->addTextBreak(1);

$section->addText('Order Value: £125,000', null, 'Body');
$section->addText('Retention: 5%', null, 'Body');
$section->addText('Completion Date: 30 September 2026', null, 'Body');

$section->addTextBreak(1);

$section->addText('Description:', ['bold' => true], 'Body');
$section->addText(
    'The subcontractor shall provide concrete works for the foundation '
    . 'in accordance with the design drawings referenced in this order.',
    null,
    'Body'
);

$section->addTextBreak(1);

$section->addText('Signed by main contractor: _____________________', null, 'Body');
$section->addText('Signed by subcontractor: _____________________', null, 'Body');

$out = __DIR__ . '/sample-subcontract-order.docx';
IOFactory::createWriter($word, 'Word2007')->save($out);

echo "Wrote {$out}\n";
echo 'Size: ' . filesize($out) . " bytes\n";
