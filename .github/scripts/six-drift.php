<?php

declare(strict_types=1);

/*
 * Compares the currency codes, numeric codes and minor units of this library
 * with ISO 4217 list one, as published by SIX Group (the maintenance agency).
 * Names and countries are curated by hand and deliberately not compared.
 *
 * Exits with 1 and prints the differences when the data has drifted.
 */

use Alcohol\ISO4217;

require __DIR__.'/../../vendor/autoload.php';

const SOURCE = 'https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/lists/list-one.xml';

// Codes ISO 4217 lists but this library leaves out on purpose, see README.md.
const EXCLUDED = [
    'BOV', 'CHE', 'CHW', 'CLF', 'COU', 'MXV', 'USN', 'UYI', 'UYW', 'XAD',
    'XAG', 'XAU', 'XBA', 'XBB', 'XBC', 'XBD', 'XDR', 'XPD', 'XPT', 'XSU',
    'XTS', 'XUA', 'XXX', 'SVC',
];

$xml = file_get_contents(SOURCE, false, stream_context_create([
    'http' => ['user_agent' => 'iso4217-drift-check', 'timeout' => 30],
]));
if (false === $xml) {
    fwrite(\STDERR, 'Could not download '.SOURCE.\PHP_EOL);
    exit(2);
}

$list = simplexml_load_string($xml);
if (false === $list || !isset($list->CcyTbl)) {
    fwrite(\STDERR, 'Could not parse '.SOURCE.\PHP_EOL);
    exit(2);
}

/** @var array<string, array{numeric: string, exp: string}> $six */
$six = [];
foreach ($list->CcyTbl->CcyNtry as $entry) {
    $alpha3 = (string) $entry->Ccy;
    if ('' === $alpha3 || in_array($alpha3, EXCLUDED, true)) {
        continue;
    }
    $six[$alpha3] = [
        'numeric' => (string) $entry->CcyNbr,
        'exp' => (string) $entry->CcyMnrUnts,
    ];
}

/** @var array<string, array{numeric: string, exp: string}> $library */
$library = [];
foreach ((new ISO4217())->getAll() as $currency) {
    $library[$currency['alpha3']] = [
        'numeric' => $currency['numeric'],
        'exp' => (string) $currency['exp'],
    ];
}

$problems = [];
foreach (array_diff_key($six, $library) as $alpha3 => $data) {
    $problems[] = sprintf('%s (%s) is in ISO 4217 but not in the library', $alpha3, $data['numeric']);
}
foreach (array_diff_key($library, $six) as $alpha3 => $data) {
    $problems[] = sprintf('%s (%s) is in the library but no longer in ISO 4217', $alpha3, $data['numeric']);
}
foreach (array_intersect_key($library, $six) as $alpha3 => $data) {
    foreach (['numeric', 'exp'] as $field) {
        if ($data[$field] !== $six[$alpha3][$field]) {
            $problems[] = sprintf('%s %s is %s in the library, %s in ISO 4217', $alpha3, $field, $data[$field], $six[$alpha3][$field]);
        }
    }
}

$published = (string) ($list['Pblshd'] ?? 'unknown');
if ([] === $problems) {
    echo sprintf('No drift: %d currencies match ISO 4217 list one (published %s).', count($library), $published).\PHP_EOL;
    exit(0);
}

echo sprintf('ISO 4217 list one (published %s) differs from the library:', $published).\PHP_EOL;
foreach ($problems as $problem) {
    echo '- '.$problem.\PHP_EOL;
}
exit(1);
