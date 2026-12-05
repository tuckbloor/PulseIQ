<?php

use App\Actions\DocumentSearch;
use App\Models\DocumentRevision;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('stores workbook cell values, slide text and CSV content as searchable passages with vectors', function () {
    $disk = Storage::fake('local');
    $disk->makeDirectory('controlled-documents');
    DB::table('quality_ai_settings')->insert(['id' => 1, 'chat_model' => 'local-chat', 'embedding_model' => 'local-embed']);
    Http::fake([
        '*/api/tags' => Http::response(['models' => [['name' => 'local-embed', 'size' => 1]]]),
        '*/api/embed' => fn (Request $request) => Http::response(['embeddings' => array_fill(0, count($request['input']), [1, 0])]),
    ]);

    $files = [
        'inspection.xlsx' => [
            'xl/workbook.xml' => '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Calibration" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="rId1" Target="/xl/worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst><si><t>Quarantine cabinet</t></si></sst>',
            'xl/worksheets/sheet1.xml' => '<worksheet><sheetData><row><c r="A1" t="s"><v>0</v></c><c r="B1" t="inlineStr"><is><t>Q-03</t></is></c><c r="C1"><f>3+4</f><v>7</v></c></row></sheetData></worksheet>',
        ],
        'inspection.pptx' => [
            'ppt/slides/slide1.xml' => '<p:sld xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><p:sp><a:p><a:r><a:t>Notify quality before end of shift.</a:t></a:r></a:p></p:sp></p:sld>',
        ],
    ];
    $expected = [
        'inspection.xlsx' => "Worksheet: Calibration\nA1: Quarantine cabinet | B1: Q-03 | C1: 7",
        'inspection.pptx' => "Slide 1\nNotify quality before end of shift.",
        'inspection.csv' => "Step,Owner\nReport,Quality",
    ];

    foreach ($expected as $filename => $passage) {
        $path = 'controlled-documents/'.$filename;
        if (isset($files[$filename])) {
            $zip = new ZipArchive;
            expect($zip->open($disk->path($path), ZipArchive::CREATE))->toBeTrue();
            foreach ($files[$filename] as $entry => $xml) {
                $zip->addFromString($entry, $xml);
            }
            $zip->close();
        } else {
            $disk->put($path, $passage);
        }

        $revision = DocumentRevision::factory()->create(['filename' => $filename, 'path' => $path, 'status' => 'published']);
        app(DocumentSearch::class)->index($revision->id);
        $this->assertDatabaseHas('document_search_indexes', ['revision_id' => $revision->id, 'status' => 'ready', 'dimensions' => 2]);
        $this->assertDatabaseHas('document_search_passages', ['revision_id' => $revision->id, 'content' => $passage]);
    }
});
