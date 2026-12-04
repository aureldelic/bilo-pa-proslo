<?php
// Testovi: php tests/testovi.php

namespace Cjenik;

require __DIR__ . '/../cjenik/_sustav/ucitaj.php';
date_default_timezone_set(Util::ZONA);

$prolaz = 0;
$pad = 0;
function test(string $naziv, callable $fn): void
{
    global $prolaz, $pad;
    try {
        $fn();
        $prolaz++;
        echo "✔ $naziv\n";
    } catch (\Throwable $e) {
        $pad++;
        echo "✖ $naziv\n    " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}
function jednako($stvarno, $ocekivano, string $poruka = ''): void
{
    if ($stvarno !== $ocekivano) {
        throw new \Exception(($poruka ? "$poruka: " : '') . 'očekivano ' . var_export($ocekivano, true) . ', dobiveno ' . var_export($stvarno, true));
    }
}
function sadrzi(string $tekst, string $dio): void
{
    if (strpos($tekst, $dio) === false) throw new \Exception("nema '$dio'");
}

const DAN = 86400;
$pocetak = strtotime('2026-10-01T05:45:00Z'); // 07:45 po zagrebačkom vremenu

/** Privremena instalacija: stranica/cjenik s kopijom _sustav. */
function instalacija(): Sustav
{
    $stranica = sys_get_temp_dir() . '/cjenik-test-' . bin2hex(random_bytes(4));
    mkdir("$stranica/cjenik/_sustav", 0755, true);
    kopiraj(__DIR__ . '/../cjenik/_sustav', "$stranica/cjenik/_sustav");
    $s = new Sustav("$stranica/cjenik");
    zastitiMape($s);
    $p = Podaci::zadano();
    $p['obveznik'] = ['naziv' => 'Servis Test', 'oib' => '12345678901'];
    $p['objekt'] = ['oblik' => 'servis', 'adresa' => 'Vukovarska 20 Osijek', 'oznaka' => 'U-03'];
    $p['stavke'] = [Podaci::novaStavka(['id' => 'a1', 'naziv' => 'Servis bicikla', 'cijena' => 40, 'sidrenaCijena' => 40])];
    Podaci::pisiJson($s->datotekaPodataka(), $p);
    return $s;
}
function kopiraj(string $iz, string $u): void
{
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($iz, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $cilj = $u . substr($f->getPathname(), strlen($iz));
        $f->isDir() ? @mkdir($cilj, 0755, true) : copy($f->getPathname(), $cilj);
    }
}
function arhiva(Sustav $s): array
{
    $d = array_values(array_diff(scandir($s->korijen() . '/arhiva'), ['.', '..']));
    sort($d);
    return $d;
}

test('naziv datoteke prema Pravilniku NN 132/2026 (čl. 6. st. 3.)', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['obveznik' => ['oib' => '12345678901'], 'objekt' => ['oblik' => 'servis', 'adresa' => 'Vukovarska 20 Osijek', 'oznaka' => 'U-03']]);
    jednako(Formati::nazivDatoteke($p, 15, $pocetak, 'xml'), '12345678901_servis_Vukovarska_20_Osijek_U-03_USLUGE_015_20261001_0745.xml');
});

test('naziv datoteke: zarez iz adrese se uklanja', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['obveznik' => ['oib' => '12345678901'], 'objekt' => ['oblik' => 'salon', 'adresa' => 'Vukovarska 20, Osijek', 'oznaka' => '01']]);
    jednako(Formati::nazivDatoteke($p, 4, $pocetak, 'xml'), '12345678901_salon_Vukovarska_20_Osijek_01_USLUGE_004_20261001_0745.xml');
});

test('naziv datoteke: jedan cjenik za sva prodajna mjesta (čl. 6. st. 4.)', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['obveznik' => ['oib' => '12345678'], 'objekt' => ['oblik' => 'salon', 'adresa' => 'x', 'oznaka' => '1', 'svaMjesta' => true]]);
    jednako(Formati::nazivDatoteke($p, 1, $pocetak, 'csv'), '12345678_ZA_SVA_PRODAJNA_MJESTA_USLUGE_001_20261001_0745.csv');
});

test('naziv datoteke: nedopušteni znakovi postaju crtica', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['obveznik' => ['oib' => '12345678901'], 'objekt' => ['oblik' => 'salon', 'adresa' => 'Ilica 150/2_Zagreb', 'oznaka' => 'P_01']]);
    jednako(Formati::nazivDatoteke($p, 1, $pocetak, 'xml'), '12345678901_salon_Ilica_150-2_Zagreb_P_01_USLUGE_001_20261001_0745.xml');
});

test('ISO datum s lokalnim pomakom (ljetno i zimsko vrijeme)', function () {
    jednako(Util::iso('2026-10-01T05:45:00Z'), '2026-10-01T07:45:00+02:00');
    jednako(Util::iso('2026-12-01T06:45:00Z'), '2026-12-01T07:45:00+01:00');
});

test('parsiranje iznosa', function () {
    jednako(Util::parsirajIznos('45'), 45.0);
    jednako(Util::parsirajIznos('45,5'), 45.5);
    jednako(Util::parsirajIznos('1.234,50 €'), 1234.5);
    jednako(Util::parsirajIznos(''), null);
    jednako(is_nan(Util::parsirajIznos('abc')), true);
});

test('prikaz iznosa i datuma', function () {
    jednako(Util::novac(1234.5), "1.234,50\u{00A0}€");
    jednako(Util::datumKratko('2026-09-10'), '10.9.2026.');
    jednako(Util::datumVrijemePrikaz('2026-10-01T05:45:00Z'), '1.10.2026. u 07:45');
});

test('datum sidrenja: unos 10.9.2026. postaje ISO, neispravan se odbija', function () {
    jednako(Podaci::datumIso('10.9.2026.'), '2026-09-10');
    jednako(Podaci::datumIso(' 1.10.2026 '), '2026-10-01');
    jednako(Podaci::datumIso('2026-09-10'), '2026-09-10');
    $p = Podaci::normaliziraj(['obveznik' => ['naziv' => 'x', 'oib' => '12345678901'], 'objekt' => ['oblik' => 's', 'adresa' => 'a', 'oznaka' => '1'],
        'stavke' => [['naziv' => 'A', 'cijena' => 1, 'sidrenaCijena' => 1, 'datumSidrenja' => '31.2.2026.']]]);
    jednako(count(Podaci::provjeri($p)), 1);
    jednako(Podaci::provjeri(Podaci::normaliziraj(['obveznik' => ['naziv' => 'x'], 'objekt' => ['oblik' => 's', 'adresa' => 'a', 'oznaka' => '1'],
        'stavke' => [['naziv' => 'A', 'cijena' => 1, 'sidrenaCijena' => 1, 'datumSidrenja' => '2026-02-31']]])) !== [], true);
});

test('uvoz CSV-a: naziv ponude automatski uključuje akciju', function () {
    $put = sys_get_temp_dir() . '/cjenik-uvoz-' . bin2hex(random_bytes(4)) . '.csv';
    $zaglavlje = implode(';', Uvoz::ZAGLAVLJA);
    file_put_contents($put, "\xEF\xBB\xBF" . $zaglavlje . "\nŠišanje;Kosa;kom;12,50;;Ljetna akcija;10,00;15,00;10.9.2026.;abc123\n");
    $r = Uvoz::datoteka($put, 'cjenik.csv');
    @unlink($put);
    jednako($r['redaka'], 1);
    jednako($r['stavke'][0]['id'], 'abc123');
    jednako($r['stavke'][0]['cijena'], 12.5);
    jednako($r['stavke'][0]['sidrenaCijena'], 15.0);
    jednako($r['stavke'][0]['datumSidrenja'], '2026-09-10');
    jednako($r['stavke'][0]['akcija']['aktivna'], true);
});

test('uvoz bez šifre zadržava ID postojeće iste stavke', function () {
    $put = sys_get_temp_dir() . '/cjenik-uvoz-' . bin2hex(random_bytes(4)) . '.csv';
    file_put_contents($put, implode(';', Uvoz::ZAGLAVLJA) . "\nServis;Bicikli;sat;40;NE;;;40;2026-09-10;\n");
    $postojeci = [Podaci::novaStavka(['id' => 'stari123', 'kategorija' => 'Bicikli', 'naziv' => 'Servis', 'jedinica' => 'sat'])];
    $r = Uvoz::datoteka($put, 'cjenik.csv', $postojeci);
    @unlink($put);
    jednako($r['stavke'][0]['id'], 'stari123');
});

test('ponovni uvoz s dvije stavke istog naziva: svaka zadrži svoju šifru', function () {
    $f = tempnam(sys_get_temp_dir(), 'uvoz') . '.csv';
    file_put_contents($f, "naziv_usluge;kategorija;maloprodajna_cijena;bazna_cijena\nPregled psa;Usluge;30;30\nPregled psa;Usluge;30;30\nCijepljenje;Usluge;25;25\n");
    $prvi = Uvoz::datoteka($f, 'a.csv');
    $drugi = Uvoz::datoteka($f, 'a.csv', $prvi['stavke']);
    jednako(array_column($drugi['stavke'], 'id'), array_column($prvi['stavke'], 'id'));
    // U datoteci je stavka više nego u nacrtu: višak dobije novu šifru.
    $treci = Uvoz::datoteka($f, 'a.csv', array_slice($prvi['stavke'], 1));
    jednako($treci['redaka'], 3);
    jednako(count(array_unique(array_column($treci['stavke'], 'id'))), 3);
    unlink($f);
});

test('uvoz XLSX-a čita prvi list i Excelov serijski datum', function () {
    $put = sys_get_temp_dir() . '/cjenik-uvoz-' . bin2hex(random_bytes(4)) . '.xlsx';
    $zip = new \ZipArchive();
    $zip->open($put, \ZipArchive::CREATE);
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Import" sheetId="1" r:id="r1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet1.xml"/></Relationships>');
    $celija = function ($ref, $v, $tip = 'str') { return '<c r="' . $ref . '" t="' . $tip . '"><v>' . htmlspecialchars((string) $v, ENT_XML1) . '</v></c>'; };
    $z = ''; foreach (Uvoz::ZAGLAVLJA as $i => $h) $z .= $celija(chr(65 + $i) . '1', $h);
    $vrijednosti = ['Usluga', 'Kat', 'kom', 9.5, 'NE', '', '', 10, 46275, 'id123'];
    $d = ''; foreach ($vrijednosti as $i => $v) if ($v !== '') $d .= $celija(chr(65 + $i) . '2', $v, is_numeric($v) ? 'n' : 'str');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">' . $z . '</row><row r="2">' . $d . '</row></sheetData></worksheet>');
    $zip->close();
    $r = Uvoz::datoteka($put, 'cjenik.xlsx');
    @unlink($put);
    jednako($r['redaka'], 1);
    jednako($r['stavke'][0]['datumSidrenja'], '2026-09-10');
    jednako($r['stavke'][0]['cijena'], 9.5);
});

test('arhiva: jedna stara objava bez promjena ostaje', function () use ($pocetak) {
    $r = Arhiva::podijeli([['broj' => 1, 'datum' => Util::iso($pocetak - 90 * DAN)]], $pocetak, 30);
    jednako(count($r['zadrzi']), 1);
    jednako(count($r['obrisi']), 0);
});

test('arhiva: promjena svaki dan 40 dana, čuva se 15 dana nakon zamjene', function () use ($pocetak) {
    $o = [];
    for ($i = 0; $i < 40; $i++) $o[] = ['broj' => $i + 1, 'datum' => Util::iso($pocetak - (39 - $i) * DAN)];
    // Objava s dana i zamijenjena je na dan i+1; danas je dan 39.
    $r = Arhiva::podijeli($o, $pocetak, 15);
    jednako(count($r['zadrzi']), 17);
    jednako($r['zadrzi'][0]['broj'], 24, 'zamijenjena prije točno 15 dana još ostaje');
    $r = Arhiva::podijeli($o, $pocetak, 30);
    jednako(count($r['zadrzi']), 32);
});

test('arhiva: granica 15 dana nakon zamjene', function () use ($pocetak) {
    $o = [['broj' => 1, 'datum' => Util::iso($pocetak - 40 * DAN)], ['broj' => 2, 'datum' => Util::iso($pocetak - 15 * DAN)]];
    jednako(array_column(Arhiva::podijeli($o, $pocetak, 15)['zadrzi'], 'broj'), [1, 2]);
    $o[1]['datum'] = Util::iso($pocetak - 16 * DAN);
    jednako(array_column(Arhiva::podijeli($o, $pocetak, 15)['zadrzi'], 'broj'), [2]);
});

test('arhiva: zamijenjena davno se briše, nedavno zamijenjena ostaje', function () use ($pocetak) {
    $r = Arhiva::podijeli([
        ['broj' => 1, 'datum' => Util::iso($pocetak - 100 * DAN)],
        ['broj' => 2, 'datum' => Util::iso($pocetak - 60 * DAN)],
        ['broj' => 3, 'datum' => Util::iso($pocetak - 5 * DAN)],
    ], $pocetak, 30);
    jednako(array_column($r['zadrzi'], 'broj'), [2, 3]);
});

test('objava: nova datoteka samo kad se cijena promijeni', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    $r1 = $o->objavi($s->objavljeno(), $pocetak);
    jednako($r1['nova']['broj'], 1);
    jednako(arhiva($s), ['12345678901_servis_Vukovarska_20_Osijek_U-03_USLUGE_001_20261001_0745.xml']);

    $r2 = $o->objavi($s->objavljeno(), $pocetak + DAN);
    jednako($r2['nova'], null);
    jednako(count(arhiva($s)), 1);

    $p = $s->objavljeno();
    $p['stavke'][0]['cijena'] = '45,00';
    $r3 = $o->objavi($p, $pocetak + 2 * DAN);
    jednako($r3['nova']['broj'], 2);
    jednako(count(arhiva($s)), 2);

    $xml = file_get_contents($s->korijen() . '/cjenik.xml');
    sadrzi($xml, '<brojPohrane>2</brojPohrane>');
    sadrzi($xml, '<maloprodajnaCijena valuta="EUR">45.00</maloprodajnaCijena>');
    sadrzi($xml, '<baznaCijena valuta="EUR" datum="2026-09-10">40.00</baznaCijena>');
    sadrzi($xml, '<oibIliMaticniBroj>12345678901</oibIliMaticniBroj>');
    jednako(simplexml_load_string($xml) !== false, true, 'XML je ispravan');
    sadrzi(file_get_contents($s->korijen() . '/index.html'), 'Servis bicikla');
    jednako(is_file($s->korijen() . '/cjenik-widget.js'), true);
});

test('objava: 40 dnevnih promjena briše datoteke izvan arhive', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    for ($i = 0; $i < 40; $i++) {
        $p = $s->objavljeno();
        $p['stavke'][0]['cijena'] = 40 + $i;
        $o->objavi($p, $pocetak + $i * DAN);
    }
    $d = arhiva($s);
    // Zadano: 30 dana nakon zamjene.
    jednako(count($d), 32);
    jednako(count($s->objavljeno()['objave']), 32);
    jednako(strpos($d[0], '_USLUGE_009_') !== false, true, 'najstarija je br. 9');
    jednako($s->objavljeno()['brojPohrane'], 40);
});

test('čišćenje arhive bez nove objave (cijene se dugo ne mijenjaju)', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    $o->objavi($s->objavljeno(), $pocetak);
    $p = $s->objavljeno();
    $p['stavke'][0]['cijena'] = 50;
    $o->objavi($p, $pocetak + DAN);
    $p = $s->objavljeno();
    $p['stavke'][0]['cijena'] = 55;
    $o->objavi($p, $pocetak + 2 * DAN);
    jednako(count(arhiva($s)), 3);
    // 60 dana kasnije: prethodne su zamijenjene davno, ostaje samo važeća.
    $obrisano = $o->pocisti($pocetak + 62 * DAN);
    jednako(count($obrisano), 2);
    jednako(count(arhiva($s)), 1);
    jednako(strpos(arhiva($s)[0], '_003_') !== false, true);
});

test('početak akcije pamti najnižu cijenu iz prethodnih 30 dana', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    $o->objavi($s->objavljeno(), $pocetak);
    foreach ([[5, 38], [10, 42]] as [$dan, $cijena]) {
        $p = $s->objavljeno();
        $p['stavke'][0]['cijena'] = $cijena;
        $o->objavi($p, $pocetak + $dan * DAN);
    }
    $p = $s->objavljeno();
    $p['stavke'][0]['cijena'] = 35;
    $p['stavke'][0]['akcija'] = ['aktivna' => true, 'naziv' => 'Jesenska akcija', 'najniza30' => null];
    $o->objavi($p, $pocetak + 12 * DAN);
    jednako($s->objavljeno()['stavke'][0]['akcija']['najniza30'], 38.0);
    $xml = file_get_contents($s->korijen() . '/cjenik.xml');
    sadrzi($xml, '<posebanOblikProdaje primijenjen="da">Jesenska akcija</posebanOblikProdaje>');
    sadrzi($xml, '<najnizaCijena30Dana valuta="EUR">38.00</najnizaCijena30Dana>');
});

test('objava odbija nepotpune podatke', function () use ($pocetak) {
    $s = instalacija();
    $p = $s->objavljeno();
    $p['stavke'][] = Podaci::novaStavka(['naziv' => '', 'cijena' => 'x']);
    try {
        (new Objava($s))->objavi($p, $pocetak);
        throw new \Exception('nije bacio grešku');
    } catch (GreskaProvjere $e) {
        jednako(count($e->greske) >= 2, true);
    }
});

test('nacrt se ne objavljuje dok se ne klikne Objavi', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    $o->objavi($s->objavljeno(), $pocetak);
    $n = $s->nacrt();
    $n['stavke'][0]['cijena'] = 99;
    $s->spremiNacrt($n);
    jednako($s->nacrt()['stavke'][0]['cijena'], 99);
    jednako($s->objavljeno()['stavke'][0]['cijena'], 40.0);
    $o->pocisti($pocetak + 40 * DAN);
    jednako(strpos(file_get_contents($s->korijen() . '/cjenik.xml'), '99.00'), false);
    jednako($o->imaPromjena($s->nacrt()), true);
});

test('XML escaping', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['obveznik' => ['naziv' => 'A & B <d.o.o.>'], 'objekt' => ['oblik' => 's', 'adresa' => 'a', 'oznaka' => '1'],
        'stavke' => [['naziv' => 'Pranje "Premium"', 'cijena' => 1, 'sidrenaCijena' => 1]]]);
    $xml = Formati::xml($p, 1, $pocetak);
    sadrzi($xml, 'A &amp; B &lt;d.o.o.&gt;');
    sadrzi($xml, 'Pranje &quot;Premium&quot;');
    jednako(simplexml_load_string($xml) !== false, true);
});

test('napomena iznad tablice: naslov i odlomci, escaping', function () {
    $p = Podaci::normaliziraj(['uvodNaslov' => 'Napomena <b>', 'uvod' => "Prvi  odlomak.\r\n\r\n\r\n\r\nDrugi & treći\nred", 'stavke' => [['naziv' => 'Pregled', 'cijena' => 1, 'sidrenaCijena' => 1]]]);
    jednako($p['uvod'], "Prvi odlomak.\n\nDrugi & treći\nred");
    $html = Prikaz::tablica($p);
    sadrzi($html, "<div class=\"cjenik-uvod\"><p class=\"cjenik-uvod-naslov\">Napomena &lt;b&gt;</p><p>Prvi odlomak.</p><p>Drugi &amp; treći<br>\nred</p></div>");
    jednako(strpos($html, 'cjenik-uvod') < strpos($html, '<table'), true);
    jednako(strpos(Prikaz::tablica(Podaci::normaliziraj(['stavke' => []])), 'cjenik-uvod'), false);
});

test('umetanje u stranicu i zaštita putanja', function () use ($pocetak) {
    $s = instalacija();
    $stranica = $s->stranica();
    mkdir("$stranica/usluge");
    file_put_contents("$stranica/usluge/index.html", "<p>a</p>\n" . Prikaz::OZNAKA_POCETAK . 'staro' . Prikaz::OZNAKA_KRAJ . "\n<p>b</p>");
    $p = $s->objavljeno();
    $p['umetni'] = ['usluge/index.html', '../izvan.html', 'cjenik/index.html', 'nema.html'];
    Podaci::pisiJson($s->datotekaPodataka(), $p);
    $r = (new Objava($s))->objavi($s->objavljeno(), $pocetak);
    jednako($r['umetnuto'], ['usluge/index.html']);
    jednako(count($r['upozorenja']), 3);
    $html = file_get_contents("$stranica/usluge/index.html");
    sadrzi($html, 'Servis bicikla');
    sadrzi($html, 'href="../cjenik/cjenik.xml"');
    jednako(strpos($html, 'staro'), false);
});

test('podaci nisu čitljivi kao obični tekst (PHP zaštita)', function () {
    $s = instalacija();
    jednako(strncmp(file_get_contents($s->datotekaPodataka()), '<?php', 5), 0);
    jednako(is_file($s->podaci('.htaccess')), true);
});

test('ažuriranje iz zipa mijenja _sustav, a podatke ne dira', function () use ($pocetak) {
    $s = instalacija();
    (new Objava($s))->objavi($s->objavljeno(), $pocetak);
    $zipPut = sys_get_temp_dir() . '/cjenik-azur-' . bin2hex(random_bytes(4)) . '.zip';
    $zip = new \ZipArchive();
    $zip->open($zipPut, \ZipArchive::CREATE);
    $izvor = realpath(__DIR__ . '/../cjenik/_sustav');
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($izvor, \FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = substr($f->getPathname(), strlen($izvor) + 1);
        $zip->addFile($f->getPathname(), "cjenik/_sustav/$rel");
    }
    $zip->addFromString('cjenik/_sustav/VERZIJA', "9.9.9\n");
    $zip->addFromString('cjenik/_sustav/../../zlo.php', 'x');
    $zip->addFromString('cjenik/admin/index.php', "<?php // nova\n");
    $zip->close();

    $prije = file_get_contents($s->datotekaPodataka());
    $v = (new Azuriranje($s))->instalirajZip($zipPut);
    jednako($v, '9.9.9');
    jednako($s->verzija(), '9.9.9');
    jednako(file_get_contents($s->datotekaPodataka()), $prije, 'podaci netaknuti');
    jednako(count(arhiva($s)), 1, 'arhiva netaknuta');
    jednako(is_dir($s->korijen() . '/_sustav.stari'), false);
    jednako(is_file(dirname($s->korijen()) . '/zlo.php'), false, 'zip-slip');
    sadrzi(file_get_contents($s->korijen() . '/admin/index.php'), 'nova');
    jednako(is_file($s->podaci('osvjezi')), true);
});

test('ažuriranje odbija zip bez plugina', function () {
    $s = instalacija();
    $zipPut = sys_get_temp_dir() . '/cjenik-krivi-' . bin2hex(random_bytes(4)) . '.zip';
    $zip = new \ZipArchive();
    $zip->open($zipPut, \ZipArchive::CREATE);
    $zip->addFromString('nesto/drugo.txt', 'x');
    $zip->close();
    try {
        (new Azuriranje($s))->instalirajZip($zipPut);
        throw new \Exception('nije bacio grešku');
    } catch (\RuntimeException $e) {
        sadrzi($e->getMessage(), 'VERZIJA');
    }
    jednako(is_file($s->sustav('lib/Sustav.php')), true, 'stari kod ostaje');
});

/* ---------- Prijava i reset lozinke ---------- */

function zahtjev(string $host = 'salonana.hr', string $ip = '10.0.0.1'): void
{
    $_SERVER['HTTP_HOST'] = $host;
    $_SERVER['SCRIPT_NAME'] = '/cjenik/admin/index.php';
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['REMOTE_ADDR'] = $ip;
    $_SESSION = [];
}

test('instalacija traži ispravan e-mail i lozinku; e-mail je korisničko ime', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    jednako($a->instaliraj('nije-email', 'dugacka-lozinka'), 'Upiši ispravnu e-mail adresu.');
    jednako($a->instaliraj('ana@salonana.hr', 'kratka') !== null, true);
    jednako($a->instaliraj(' Ana@SalonAna.hr ', 'dugacka-lozinka'), null);
    jednako($a->email(), 'ana@salonana.hr');
    jednako($s->postavke()['adresa'], 'https://salonana.hr/cjenik/admin/');
    jednako($a->instaliraj('drugi@x.hr', 'dugacka-lozinka'), 'Plugin je već instaliran.');

    zahtjev();
    jednako($a->prijava('drugi@salonana.hr', 'dugacka-lozinka'), 'Pogrešan e-mail ili lozinka.');
    jednako($a->prijava('ana@salonana.hr', 'kriva-lozinka'), 'Pogrešan e-mail ili lozinka.');
    jednako($a->prijava('ANA@salonana.hr', 'dugacka-lozinka'), null);
    jednako($a->prijavljen(), true);
});

test('previše pokušaja prijave blokira IP', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'dugacka-lozinka');
    for ($i = 0; $i < Auth::MAKS_POKUSAJA; $i++) $a->prijava('ana@salonana.hr', 'krivo');
    sadrzi((string) $a->prijava('ana@salonana.hr', 'dugacka-lozinka'), 'Previše');
    zahtjev('salonana.hr', '10.0.0.2');
    jednako($a->prijava('ana@salonana.hr', 'dugacka-lozinka'), null, 'drugi IP nije blokiran');
});

test('reset lozinke e-mailom: poveznica koristi spremljenu adresu, jednokratna je', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'stara-lozinka-1');
    $poslano = [];
    Posta::$prijevoz = function ($poruka) use (&$poslano) { $poslano[] = $poruka; };

    // Nepoznat e-mail: isti odgovor, ništa se ne šalje.
    zahtjev('napadac.com');
    jednako($a->zatraziReset('netko@drugi.hr'), null);
    jednako(count($poslano), 0);

    // Podmetnut Host ne završava u poveznici.
    jednako($a->zatraziReset('Ana@salonana.hr'), null);
    jednako(count($poslano), 1);
    jednako($poslano[0]['prima'], 'ana@salonana.hr');
    sadrzi($poslano[0]['tekst'], 'https://salonana.hr/cjenik/admin/?reset=');
    jednako(strpos($poslano[0]['tekst'], 'napadac'), false);
    jednako($poslano[0]['od'], 'noreply@salonana.hr');

    // Ponovni zahtjev odmah ne šalje novi mail.
    $a->zatraziReset('ana@salonana.hr');
    jednako(count($poslano), 1);

    preg_match('/reset=([a-f0-9]+)/', $poslano[0]['tekst'], $m);
    $token = $m[1];
    jednako($a->ispravanReset($token), true);
    jednako($a->ispravanReset(str_repeat('0', strlen($token))), false);
    jednako($a->postaviNovuLozinku($token, 'kratka') !== null, true);
    jednako($a->postaviNovuLozinku($token, 'nova-lozinka-22'), null);
    jednako($a->ispravanReset($token), false, 'jednokratna');
    jednako($a->postaviNovuLozinku($token, 'treca-lozinka-33') !== null, true);

    zahtjev();
    jednako($a->prijava('ana@salonana.hr', 'stara-lozinka-1'), 'Pogrešan e-mail ili lozinka.');
    jednako($a->prijava('ana@salonana.hr', 'nova-lozinka-22'), null);
    Posta::$prijevoz = null;
});

test('reset poveznica istječe nakon sat vremena', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'stara-lozinka-1');
    $tekst = '';
    Posta::$prijevoz = function ($poruka) use (&$tekst) { $tekst = $poruka['tekst']; };
    $a->zatraziReset('ana@salonana.hr');
    Posta::$prijevoz = null;
    preg_match('/reset=([a-f0-9]+)/', $tekst, $m);
    $p = $s->postavke();
    $p['reset']['istjece'] = time() - 1;
    $s->spremiPostavke($p);
    jednako($a->ispravanReset($m[1]), false);
    sadrzi((string) $a->postaviNovuLozinku($m[1], 'nova-lozinka-22'), 'istekla');
});

test('neuspjelo slanje e-maila javlja grešku i poništava poveznicu', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'stara-lozinka-1');
    Posta::$prijevoz = function () { throw new \RuntimeException('ne radi'); };
    sadrzi((string) $a->zatraziReset('ana@salonana.hr'), 'nije uspjelo');
    Posta::$prijevoz = null;
    jednako(isset($s->postavke()['reset']), false);
});

test('promjena e-maila traži lozinku; stara instalacija bez e-maila radi', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'stara-lozinka-1');
    jednako($a->promijeniEmail('kriva', 'nova@salonana.hr'), 'Lozinka nije točna.');
    jednako($a->promijeniEmail('stara-lozinka-1', 'Nova@SalonAna.hr'), null);
    jednako($a->email(), 'nova@salonana.hr');

    $p = $s->postavke();
    unset($p['email']);
    $s->spremiPostavke($p);
    jednako($a->prijava('', 'stara-lozinka-1'), null, 'v1.0.0 instalacija');
});

/* ---------- Slanje e-maila ---------- */

/** Pokreni lažni SMTP poslužitelj; vraća [port, izlazna datoteka, proces]. */
function lazniSmtp(): array
{
    $port = random_int(20000, 40000);
    $izlaz = sys_get_temp_dir() . '/smtp-' . bin2hex(random_bytes(4)) . '.json';
    $proces = proc_open([PHP_BINARY, __DIR__ . '/lazni-smtp.php', (string) $port, $izlaz], [1 => ['pipe', 'w']], $cijevi);
    fgets($cijevi[1]);
    return [$port, $izlaz, $proces];
}

test('SMTP: prijava, pošiljatelj, primatelj i UTF-8 poruka', function () {
    [$port, $izlaz, $proces] = lazniSmtp();
    Posta::posaljiSmtp(
        ['host' => '127.0.0.1', 'port' => $port, 'sifriranje' => 'nema', 'korisnik' => 'noreply@salonana.hr', 'lozinka' => 'tajna'],
        ['od' => 'noreply@salonana.hr', 'ime' => 'Bilo pa prošlo', 'prima' => "ana@salonana.hr\r\nBcc: zlo@x.hr", 'naslov' => 'Nova lozinka – čćžšđ',
         'tekst' => "Pozdrav\n.\nčćžšđ", 'domena' => 'salonana.hr']
    );
    proc_close($proces);
    $z = json_decode(file_get_contents($izlaz), true);
    jednako($z['naredbe'][0], 'EHLO salonana.hr');
    jednako(in_array('MAIL FROM:<noreply@salonana.hr>', $z['naredbe'], true), true);
    jednako(in_array('RCPT TO:<ana@salonana.hr  Bcc: zlo@x.hr>', $z['naredbe'], true), true, 'CRLF uklonjen, nema injekcije');
    jednako(strpos($z['data'], "\nBcc:"), false);
    sadrzi($z['data'], 'Subject: =?UTF-8?B?' . base64_encode('Nova lozinka – čćžšđ') . '?=');
    [$zaglavlja, $tijelo] = explode("\r\n\r\n", $z['data'], 2);
    jednako(base64_decode($tijelo), "Pozdrav\n.\nčćžšđ");
});

test('SMTP: kriva lozinka daje razumljivu grešku', function () {
    [$port, $izlaz, $proces] = lazniSmtp();
    try {
        Posta::posaljiSmtp(
            ['host' => '127.0.0.1', 'port' => $port, 'sifriranje' => 'nema', 'korisnik' => 'noreply@salonana.hr', 'lozinka' => 'kriva'],
            ['od' => 'noreply@salonana.hr', 'ime' => 'Cjenik', 'prima' => 'ana@salonana.hr', 'naslov' => 'x', 'tekst' => 'x', 'domena' => 'salonana.hr']
        );
        throw new \Exception('nije bacio grešku');
    } catch (\RuntimeException $e) {
        sadrzi($e->getMessage(), 'Provjeri korisničko ime i lozinku');
        sadrzi($e->getMessage(), '535');
    }
    proc_terminate($proces);
});

test('SMTP: nedostupan poslužitelj', function () {
    try {
        Posta::posaljiSmtp(['host' => '127.0.0.1', 'port' => 1, 'sifriranje' => 'nema'],
            ['od' => 'a@b.hr', 'ime' => 'C', 'prima' => 'c@d.hr', 'naslov' => 'x', 'tekst' => 'x', 'domena' => 'b.hr']);
        throw new \Exception('nije bacio grešku');
    } catch (\RuntimeException $e) {
        sadrzi($e->getMessage(), 'ne mogu se spojiti na 127.0.0.1:1');
    }
});

test('reset lozinke ide preko podešenog SMTP-a', function () {
    $s = instalacija();
    zahtjev();
    $a = new Auth($s);
    $a->instaliraj('ana@salonana.hr', 'stara-lozinka-1');
    jednako(!empty($s->postavke()['korakPosta']), true, 'nakon instalacije slijedi korak slanja e-maila');
    [$port, $izlaz, $proces] = lazniSmtp();
    $p = $s->postavke();
    $p['smtp'] = ['host' => '127.0.0.1', 'port' => $port, 'sifriranje' => 'nema', 'korisnik' => 'noreply@salonana.hr', 'lozinka' => 'tajna', 'posiljatelj' => ''];
    $s->spremiPostavke($p);
    jednako($a->zatraziReset('ana@salonana.hr'), null);
    proc_close($proces);
    $z = json_decode(file_get_contents($izlaz), true);
    jednako(in_array('RCPT TO:<ana@salonana.hr>', $z['naredbe'], true), true);
    [, $tijelo] = explode("\r\n\r\n", $z['data'], 2);
    sadrzi(base64_decode($tijelo), 'https://salonana.hr/cjenik/admin/?reset=');
});

test('provjera dostupnosti PHP mail()', function () {
    jednako(in_array(Posta::mailDostupan(), ['da', 'ne'], true), true);
    jednako(Posta::posiljatelj(['adresa' => 'https://www.salonana.hr/cjenik/admin/']), 'noreply@salonana.hr');
    jednako(Posta::posiljatelj(['smtp' => ['host' => 'x', 'korisnik' => 'k@a.hr', 'posiljatelj' => '']]), 'k@a.hr');
    jednako(Posta::posiljatelj(['smtp' => ['host' => 'x', 'korisnik' => 'k@a.hr', 'posiljatelj' => 'p@a.hr']]), 'p@a.hr');
});

test('tema javne stranice: zadano svijetla, tamna ne mijenja XML', function () use ($pocetak) {
    $s = instalacija();
    $o = new Objava($s);
    $o->objavi($s->objavljeno(), $pocetak);
    sadrzi(file_get_contents($s->korijen() . '/index.html'), 'data-tema="svijetla"');
    $p = $s->objavljeno();
    $p['tema'] = 'tamna';
    Podaci::pisiJson($s->datotekaPodataka(), $p);
    $r = $o->objavi($s->objavljeno(), $pocetak + DAN);
    jednako($r['nova'], null, 'tema ne stvara novi XML');
    sadrzi(file_get_contents($s->korijen() . '/index.html'), 'data-tema="tamna"');
});

/* ---------- Provjera zaštite podataka ---------- */

/** Pokreni poslužitelj nad korijenom stranice; vraća [proces, port]. */
function posluzitelj(array $naredba, string $korijen): array
{
    $port = random_int(40001, 50000);
    $naredba = array_map(function ($d) use ($port) { return str_replace('{port}', (string) $port, $d); }, $naredba);
    $proces = proc_open($naredba, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $c, $korijen);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
    return [$proces, $port];
}

test('provjera zaštite: PHP poslužitelj ne izlaže podatke', function () {
    $s = instalacija();
    [$proces, $port] = posluzitelj([PHP_BINARY, '-S', '127.0.0.1:{port}'], $s->stranica());
    $r = Sigurnost::provjeri($s, "http://127.0.0.1:$port/cjenik/admin/");
    proc_terminate($proces);
    jednako($r['stanje'], 'ok', $r['poruka']);
    jednako($r['url'], "http://127.0.0.1:$port/cjenik/_podaci/provjera.php");
});

test('provjera zaštite: poslužitelj koji ne izvršava PHP je otkriven', function () {
    $s = instalacija();
    [$proces, $port] = posluzitelj(['python3', '-m', 'http.server', '{port}', '--bind', '127.0.0.1'], $s->stranica());
    $r = Sigurnost::provjeri($s, "http://127.0.0.1:$port/cjenik/admin/");
    proc_terminate($proces);
    jednako($r['stanje'], 'izlozeno');
});

test('provjera zaštite: nedostupan poslužitelj daje "nepoznato"', function () {
    $s = instalacija();
    jednako(Sigurnost::provjeri($s, 'http://127.0.0.1:1/cjenik/admin/')['stanje'], 'nepoznato');
});

test('provjera zaštite uvijek ide na vlastiti poslužitelj (podmetnut Host)', function () {
    $s = instalacija();
    [$proces, $port] = posluzitelj([PHP_BINARY, '-S', '127.0.0.1:{port}'], $s->stranica());
    // Ime domene ne postoji, ali veza ide na IP poslužitelja.
    $r = Sigurnost::provjeri($s, "http://napadac.invalid:$port/cjenik/admin/", '127.0.0.1');
    proc_terminate($proces);
    jednako($r['stanje'], 'ok', $r['poruka']);
});

test('CSV: propisani stupci, propisanim redom, UTF-8 bez BOM-a', function () use ($pocetak) {
    $p = Podaci::normaliziraj(['stavke' => [
        ['naziv' => 'Šišanje; kratka kosa', 'cijena' => 25, 'sidrenaCijena' => 22],
        ['naziv' => 'Pramenovi', 'cijena' => 68, 'sidrenaCijena' => 80, 'akcija' => ['aktivna' => true, 'naziv' => 'Jesen', 'najniza30' => 80]],
    ]]);
    jednako(Formati::csv($p), "naziv_usluge;maloprodajna_cijena_usluge;poseban_oblik_prodaje;bazna_cijena_usluge\r\n"
        . "\"Šišanje; kratka kosa\";25.00;NE;22.00\r\nPramenovi;68.00;DA;80.00\r\n");
});

test('uvoz prihvaća CSV koji plugin objavljuje (bazna cijena, bez datuma)', function () {
    $p = Podaci::normaliziraj(['stavke' => [['naziv' => 'Muško šišanje', 'cijena' => 15, 'sidrenaCijena' => 14]]]);
    $put = sys_get_temp_dir() . '/uvoz-' . bin2hex(random_bytes(4)) . '.csv';
    file_put_contents($put, Formati::csv($p));
    $r = Uvoz::datoteka($put, 'cjenik.csv');
    jednako($r['stavke'][0]['naziv'], 'Muško šišanje');
    jednako($r['stavke'][0]['sidrenaCijena'], 14.0);
    jednako($r['stavke'][0]['datumSidrenja'], '2026-09-10');
});

test('provjera: OIB ili matični broj je obavezan', function () {
    $osnova = ['obveznik' => ['naziv' => 'x', 'oib' => ''], 'objekt' => ['oblik' => 's', 'adresa' => 'a', 'oznaka' => '1'],
        'stavke' => [['naziv' => 'A', 'cijena' => 1, 'sidrenaCijena' => 1]]];
    sadrzi(implode(' ', Podaci::provjeri(Podaci::normaliziraj($osnova))), 'OIB ili matični broj');
    $osnova['obveznik']['oib'] = '12345678';
    jednako(Podaci::provjeri(Podaci::normaliziraj($osnova)), []);
    $osnova['objekt'] = ['oblik' => '', 'adresa' => '', 'oznaka' => '', 'svaMjesta' => true];
    jednako(Podaci::provjeri(Podaci::normaliziraj($osnova)), [], 'za sva mjesta adresa nije potrebna');
});

echo "\n$prolaz prošlo, $pad palo\n";
exit($pad ? 1 : 0);
