<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Contact;
use App\Models\User;
use App\Services\ContactVcardImport;

final class ContactVcardImportTest extends DatabaseTestCase
{
    public function testParsesV21OutlookStyleAndMapsFields(): void
    {
        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:2.1
N;CHARSET=UTF-8:Rossi;Mario;Luigi;Dott.;
FN;CHARSET=UTF-8:Dott. Mario Luigi Rossi
ORG;CHARSET=UTF-8:Acme Srl
TITLE;CHARSET=UTF-8:Direttore
TEL;WORK;VOICE:+39 06 1234567
TEL;CELL:+39 333 1234567
TEL;HOME;VOICE:06111222
EMAIL;PREF;INTERNET:mario.rossi@acme.example
EMAIL;INTERNET:privato@example.test
ADR;WORK;CHARSET=UTF-8:;;Via Roma 1;Roma;RM;00100;Italia
NOTE;CHARSET=UTF-8:Cliente storico
URL:https://acme.example
BDAY:19800315
END:VCARD
VCF;
        $rows = ContactVcardImport::parse($vcf);
        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame('Mario', $row['first_name']);
        $this->assertSame('Rossi', $row['last_name']);
        $this->assertSame('Luigi', $row['middle_name']);
        $this->assertSame('Dott.', $row['name_title']);
        $this->assertSame('Acme Srl', $row['company']);
        $this->assertSame('Direttore', $row['job_title']);
        $this->assertSame('mario.rossi@acme.example', $row['email']);
        $this->assertSame('privato@example.test', $row['email2']);
        $this->assertNotSame('', (string) $row['phone_mobile']);
        $this->assertNotSame('', (string) $row['phone_business']);
        $this->assertNotSame('', (string) $row['phone_home']);
        $types = array_column($row['phone_rows'], 'type');
        $this->assertContains('mobile', $types);
        $this->assertContains('business', $types);
        $this->assertStringContainsString('Via Roma 1', $row['address']);
        $this->assertStringContainsString('Roma', $row['address']);
        $this->assertSame('Cliente storico', $row['notes']);
        $this->assertSame('https://acme.example', $row['website']);
        $this->assertSame('1980-03-15', $row['birth_date']);
    }

    public function testParsesMultiContactV30AndQuotedPrintable(): void
    {
        $vcf = "BEGIN:VCARD\nVERSION:3.0\nN:Bianchi;Anna;;;\nFN:Anna Bianchi\nEMAIL:anna@example.test\nEND:VCARD\n"
            . "BEGIN:VCARD\nVERSION:3.0\nN;CHARSET=UTF-8;ENCODING=QUOTED-PRINTABLE:Verdi;Luca;;;\n"
            . "FN;CHARSET=UTF-8;ENCODING=QUOTED-PRINTABLE:Luca Verdi\n"
            . "NOTE;CHARSET=UTF-8;ENCODING=QUOTED-PRINTABLE:Nota=20con=20spazi\nEND:VCARD\n";
        $rows = ContactVcardImport::parse($vcf);
        $this->assertCount(2, $rows);
        $this->assertSame('Anna', $rows[0]['first_name']);
        $this->assertSame('Bianchi', $rows[0]['last_name']);
        $this->assertSame('Luca', $rows[1]['first_name']);
        $this->assertSame('Verdi', $rows[1]['last_name']);
        $this->assertSame('Nota con spazi', $rows[1]['notes']);
    }

    public function testParsesFoldedLinesAndPhotoBase64(): void
    {
        // 1x1 PNG
        $png = base64_encode(
            hex2bin(
                '89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c489'
                . '0000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082'
            ) ?: ''
        );
        $folded = 'PHOTO;ENCODING=b;TYPE=PNG:' . substr($png, 0, 40) . "\n " . substr($png, 40);
        $vcf = "BEGIN:VCARD\nVERSION:3.0\nN:Foto;Con;;;\nFN:Con Foto\n" . $folded . "\nEND:VCARD\n";
        $rows = ContactVcardImport::parse($vcf);
        $this->assertCount(1, $rows);
        $this->assertNotSame('', $rows[0]['_photo_bin']);
        $this->assertSame('image/png', $rows[0]['_photo_mime']);
    }

    public function testSkipsDuplicatesByEmailPhoneAndName(): void
    {
        $uid = $this->user('VCard', 'vcard-owner@example.test');
        Contact::create([
            'user_id' => $uid,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'display_as' => 'Rossi, Mario',
            'email' => 'mario@acme.example',
            'phone_mobile' => '+39 333 9998877',
            'shared_with_family' => 0,
        ]);

        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
N:Rossi;Mario;;;
FN:Mario Rossi
EMAIL:mario@acme.example
END:VCARD
BEGIN:VCARD
VERSION:3.0
N:Nuovo;Contatto;;;
FN:Contatto Nuovo
TEL;TYPE=CELL:3339998877
END:VCARD
BEGIN:VCARD
VERSION:3.0
N:Altro;Persona;;;
FN:Persona Altro
EMAIL:altro@example.test
END:VCARD
VCF;
        $parsed = ContactVcardImport::parse($vcf);
        $annotated = ContactVcardImport::annotateDuplicates($uid, $parsed);
        $this->assertSame(2, $annotated['duplicates']);
        $this->assertTrue((bool) $annotated['contacts'][0]['_duplicate']);
        $this->assertTrue((bool) $annotated['contacts'][1]['_duplicate']);
        $this->assertFalse((bool) $annotated['contacts'][2]['_duplicate']);
        $this->assertTrue((bool) $annotated['contacts'][2]['_selectable']);
    }

    public function testStageConfirmImportsAndSkipsDuplicates(): void
    {
        $uid = $this->user('Import', 'vcard-import@example.test');
        $vcf = <<<'VCF'
BEGIN:VCARD
VERSION:3.0
N:Verdi;Giulia;;;
FN:Giulia Verdi
ORG:Studio Verdi
TITLE:Avvocato
EMAIL:giulia@verdi.example
TEL;TYPE=WORK:+39 02 445566
NOTE:Importata da Outlook
END:VCARD
BEGIN:VCARD
VERSION:3.0
N:Verdi;Giulia;;;
FN:Giulia Verdi
EMAIL:giulia@verdi.example
END:VCARD
VCF;
        $tmp = tempnam(sys_get_temp_dir(), 'vcf');
        $this->assertNotFalse($tmp);
        $path = $tmp . '.vcf';
        @unlink($tmp);
        file_put_contents($path, $vcf);

        $staged = ContactVcardImport::stageFromUpload($uid, [
            'name' => 'outlook.vcf',
            'type' => 'text/vcard',
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($path),
        ]);
        @unlink($path);

        $this->assertNotSame('', $staged['token']);
        $this->assertCount(2, $staged['contacts']);
        $this->assertSame(1, $staged['duplicates']);

        $indices = [];
        foreach ($staged['contacts'] as $i => $row) {
            if (!empty($row['_selectable'])) {
                $indices[] = $i;
            }
        }
        $result = ContactVcardImport::confirm($uid, $staged['token'], $indices, false);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['duplicates']);

        $listed = Contact::listed([$uid], $uid);
        $this->assertCount(1, $listed);
        $this->assertSame('Giulia', (string) $listed[0]['first_name']);
        $this->assertSame('Verdi', (string) $listed[0]['last_name']);
        $this->assertSame('Studio Verdi', (string) $listed[0]['company']);
        $this->assertSame('Avvocato', (string) $listed[0]['job_title']);
        $this->assertSame('giulia@verdi.example', (string) $listed[0]['email']);
        $this->assertStringContainsString('Importata', (string) $listed[0]['notes']);
    }

    public function testImportFormViewHasUploadAndPreviewControls(): void
    {
        $preview = null;
        ob_start();
        require dirname(__DIR__) . '/views/app/contact-import.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('Importa vCard', $html);
        $this->assertStringContainsString('name="file"', $html);
        $this->assertStringContainsString('.vcf', $html);
        $this->assertStringContainsString('action="/app/rubrica/importa"', $html);

        $preview = [
            'token' => 'abc123',
            'contacts' => [[
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'company' => 'Analytical',
                'email' => 'ada@example.test',
                'phone_mobile' => '333',
                '_selectable' => true,
                '_duplicate' => false,
                '_has_photo' => true,
                '_skip_reason' => '',
            ]],
            'duplicates' => 0,
            'skipped' => 0,
        ];
        ob_start();
        require dirname(__DIR__) . '/views/app/contact-import.php';
        $previewHtml = (string) ob_get_clean();
        $this->assertStringContainsString('Anteprima', $previewHtml);
        $this->assertStringContainsString('name="import[]"', $previewHtml);
        $this->assertStringContainsString('Ada', $previewHtml);
        $this->assertStringContainsString('Importa selezionati', $previewHtml);
        $this->assertStringContainsString('shared_with_family', $previewHtml);
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'hash',
            'status' => 1,
        ]);
    }
}
