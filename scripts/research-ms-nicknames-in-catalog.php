<?php

declare(strict_types=1);

/**
 * Scan ERP product titles for MS nickname / alternate-name groups.
 * Prints only groups where ≥2 distinct name forms appear in the catalog
 * (or a catalog form + a well-known customer nickname that differs).
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

/** @var list<array{id: string, canonical: string, forms: list<string>}> $groups */
$groups = [
    ['id' => 'nu_gundam', 'canonical' => 'Nu Gundam', 'forms' => ['nu gundam', 'ν gundam', 'νgundam', 'rx-93 nu', 'rx-93']],
    ['id' => 'hi_nu_gundam', 'canonical' => 'Hi-Nu Gundam', 'forms' => ['hi-nu', 'hi nu', 'hi-ν', 'hi-v', 'hiv', 'rx-93-v2', 'rx-93-ν2']],
    ['id' => 'god_burning', 'canonical' => 'God Gundam', 'forms' => ['god gundam', 'burning gundam', 'kamiki burning', 'try burning', 'build burning']],
    ['id' => 'mk_ii', 'canonical' => 'Gundam Mk-II', 'forms' => ['mk-ii', 'mk ii', 'mk2', 'mk 2', 'rx-178']],
    ['id' => 'turn_a', 'canonical' => 'Turn A Gundam', 'forms' => ['turn a', 'turn-a', '∀', 'forall', 'wd-m']],
    ['id' => 'zeta', 'canonical' => 'Zeta Gundam', 'forms' => ['zeta gundam', 'z gundam', 'msz-006']],
    ['id' => 'zz', 'canonical' => 'ZZ Gundam', 'forms' => ['zz gundam', 'double zeta', 'msz-010']],
    ['id' => 'unicorn', 'canonical' => 'Unicorn Gundam', 'forms' => ['unicorn', 'rx-0', 'banshee', 'phenex', 'destroy mode']],
    ['id' => 'sazabi', 'canonical' => 'Sazabi', 'forms' => ['sazabi', 'nightingale', 'msn-04']],
    ['id' => 'sinanju', 'canonical' => 'Sinanju', 'forms' => ['sinanju', 'sinanju stein']],
    ['id' => 'wing_zero', 'canonical' => 'Wing Gundam Zero', 'forms' => ['wing zero', 'wing gundam zero', 'xxxg-00w0', 'ew']],
    ['id' => 'deathscythe', 'canonical' => 'Deathscythe', 'forms' => ['deathscythe', 'death scythe', 'deathscythe hell']],
    ['id' => 'heavyarms', 'canonical' => 'Heavyarms', 'forms' => ['heavyarms', 'heavy arms']],
    ['id' => 'sandrock', 'canonical' => 'Sandrock', 'forms' => ['sandrock', 'sand rock']],
    ['id' => 'shenlong_altron', 'canonical' => 'Shenlong / Altron', 'forms' => ['shenlong', 'altron', 'shen long']],
    ['id' => 'tallgeese', 'canonical' => 'Tallgeese', 'forms' => ['tallgeese', 'tall geese']],
    ['id' => 'epyon', 'canonical' => 'Epyon', 'forms' => ['epyon']],
    ['id' => 'freedom', 'canonical' => 'Freedom Gundam', 'forms' => ['freedom', 'zgmf-x10a', 'strike freedom']],
    ['id' => 'justice', 'canonical' => 'Justice Gundam', 'forms' => ['justice', 'infinite justice']],
    ['id' => 'destiny', 'canonical' => 'Destiny Gundam', 'forms' => ['destiny gundam', 'destiny']],
    ['id' => 'strike', 'canonical' => 'Strike Gundam', 'forms' => ['strike gundam', 'aile strike', 'strike rouge']],
    ['id' => 'exia', 'canonical' => 'Gundam Exia', 'forms' => ['exia', 'gn-001', 'exia repair']],
    ['id' => '00', 'canonical' => '00 Gundam', 'forms' => ['00 gundam', '00 raiser', 'gn-0000', 'qan[t]', 'quanta', 'qant']],
    ['id' => 'dynames', 'canonical' => 'Dynames', 'forms' => ['dynames', 'gn-002']],
    ['id' => 'kyrios', 'canonical' => 'Kyrios', 'forms' => ['kyrios', 'gn-003']],
    ['id' => 'virtue_nadleeh', 'canonical' => 'Virtue / Nadleeh', 'forms' => ['virtue', 'nadleeh', 'gn-005']],
    ['id' => 'barbatos', 'canonical' => 'Barbatos', 'forms' => ['barbatos', 'lupus', 'lupus rex', 'asw-g-08']],
    ['id' => 'aerial', 'canonical' => 'Aerial', 'forms' => ['aerial', 'lfrith', 'calibarn', 'pharact']],
    ['id' => 'zaku', 'canonical' => 'Zaku', 'forms' => ['zaku', 'zaku ii', 'zaku i', 'char\'s zaku', 'char zaku', 'ms-06']],
    ['id' => 'zgok', 'canonical' => "Z'Gok", 'forms' => ["z'gok", 'zgok', "z'gock", 'msm-07']],
    ['id' => 'gouf', 'canonical' => 'Gouf', 'forms' => ['gouf', 'gouf custom', 'ms-07']],
    ['id' => 'dom', 'canonical' => 'Dom', 'forms' => ['dom', 'rick dom', 'ms-09']],
    ['id' => 'gelgoog', 'canonical' => 'Gelgoog', 'forms' => ['gelgoog', 'ms-14']],
    ['id' => 'guncannon', 'canonical' => 'Guncannon', 'forms' => ['guncannon', 'rx-77']],
    ['id' => 'guntank', 'canonical' => 'Guntank', 'forms' => ['guntank', 'rx-75']],
    ['id' => 'rx78', 'canonical' => 'RX-78-2 Gundam', 'forms' => ['rx-78-2', 'rx-78', 'grandaddy', 'og gundam']],
    ['id' => 'gp01', 'canonical' => 'GP01 Zephyranthes', 'forms' => ['gp01', 'gp-01', 'zephyranthes', 'gp01fb']],
    ['id' => 'gp02', 'canonical' => 'GP02 Physalis', 'forms' => ['gp02', 'gp-02', 'physalis']],
    ['id' => 'gp03', 'canonical' => 'GP03 Dendrobium', 'forms' => ['gp03', 'gp-03', 'dendrobium', 'stamen']],
    ['id' => 'alex', 'canonical' => 'Gundam NT-1 Alex', 'forms' => ['alex', 'nt-1', 'nt1']],
    ['id' => 'kampfer', 'canonical' => 'Kämpfer', 'forms' => ['kampfer', 'kämpfer', 'kaempfer']],
    ['id' => 'kshatriya', 'canonical' => 'Kshatriya', 'forms' => ['kshatriya', 'queen of the moon']],
    ['id' => 'nightingale', 'canonical' => 'Nightingale', 'forms' => ['nightingale']],
    ['id' => 'xi', 'canonical' => 'Xi Gundam', 'forms' => ['xi gundam', 'ξ', 'penelope']],
    ['id' => 'narrative', 'canonical' => 'Narrative Gundam', 'forms' => ['narrative', 'ii neo zeong']],
    ['id' => 'crossbone', 'canonical' => 'Crossbone Gundam', 'forms' => ['crossbone', 'x1', 'x2', 'x3']],
    ['id' => 'f91', 'canonical' => 'Gundam F91', 'forms' => ['f91', 'formula 91']],
    ['id' => 'gundam_x', 'canonical' => 'Gundam X', 'forms' => ['gundam x', 'gx', 'double x', 'gx-9900']],
    ['id' => 'gquuuuuux', 'canonical' => 'GQuuuuuuX', 'forms' => ['gquuuuuux', 'gqux', 'gquuuuuuux']],
    ['id' => 'char_counter', 'canonical' => "Char's Counterattack MS", 'forms' => ['sazabi', 'nu gundam', 'jegan']],
];

$titles = Illuminate\Support\Facades\DB::table('products')
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->pluck('description')
    ->map(static fn ($t) => mb_strtolower((string) $t))
    ->all();

$blob = implode("\n", $titles);

function formHits(string $blob, string $form): int
{
    $needle = mb_strtolower($form);
    if ($needle === '') {
        return 0;
    }

    return substr_count($blob, $needle);
}

$reported = 0;
foreach ($groups as $group) {
    $hitForms = [];
    foreach ($group['forms'] as $form) {
        $count = formHits($blob, $form);
        if ($count > 0) {
            $hitForms[$form] = $count;
        }
    }

    // Only report when catalog shows alternate naming (2+ forms) OR
    // a well-known nickname differs from canonical and at least one form hits.
    $distinct = array_keys($hitForms);
    if (count($distinct) < 2) {
        continue;
    }

    // Skip if all hits are essentially the same token family with no real nickname split
    // (still show — user asked for different names/nicknames present in catalog).
    $reported++;
    echo $group['id'].' | '.$group['canonical'].PHP_EOL;
    foreach ($hitForms as $form => $count) {
        echo '  - '.$form.' ('.$count.' title hits)'.PHP_EOL;
    }
    echo PHP_EOL;
}

echo 'GROUPS_WITH_ALT_NAMES='.$reported.PHP_EOL;
