<?php

declare(strict_types=1);

/**
 * Same-suit nicknames / alt names for every MS in ms-identity-catalog-list.txt.
 *
 * Rules:
 * - Only alternate names that mean the SAME mobile suit
 * - Never merge related-but-different suits (Nu≠Hi-Nu, Freedom≠Strike Freedom,
 *   Unicorn≠Banshee≠Phenex, Sazabi≠Nightingale, Shenlong≠Altron, etc.)
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$labelsPath = storage_path('app/ms-identity-catalog-list.txt');
$raw = file($labelsPath, FILE_IGNORE_NEW_LINES) ?: [];
$catalogLabels = [];
foreach ($raw as $line) {
    if (preg_match('/^\s*\d+\.\s+(.+)$/u', $line, $m) === 1) {
        $catalogLabels[] = trim($m[1]);
    }
}

/**
 * Map: match needle (lowercase substring against catalog label) => nicknames.
 * First matching catalog label wins for that entry.
 *
 * @var list<array{match: list<string>, canonical_hint: string, nicknames: list<string>, notes?: string}>
 */
$dictionary = [
    // UC / Origin / 0079 / Z / ZZ / CCA / Unicorn / NT / Hathaway
    ['match' => ['rx-78-2 gundam', 'rx-78-02 gundam'], 'canonical_hint' => 'RX-78-2 Gundam', 'nicknames' => ['Grandaddy', 'OG Gundam', 'First Gundam', 'RX-78', 'White Devil']],
    ['match' => ['gundam nt-1 alex', 'alex'], 'canonical_hint' => 'Gundam NT-1 Alex', 'nicknames' => ['Alex', 'NT-1', 'NT1', 'Gundam NT-1']],
    ['match' => ['guncannon'], 'canonical_hint' => 'Guncannon', 'nicknames' => ['RX-77', 'RX-77-2']],
    ['match' => ['guntank'], 'canonical_hint' => 'Guntank', 'nicknames' => ['RX-75']],
    ['match' => ['chars zaku ii', "char's zaku ii"], 'canonical_hint' => "Char's Zaku II", 'nicknames' => ["Char's Zaku", 'Red Comet Zaku', 'MS-06S']],
    ['match' => ['zaku ii'], 'canonical_hint' => 'Zaku II', 'nicknames' => ['Zaku', 'MS-06', 'MS-06F']],
    ['match' => ['zaku i'], 'canonical_hint' => 'Zaku I', 'nicknames' => ['Old Zaku', 'MS-05']],
    ['match' => ['gouf'], 'canonical_hint' => 'Gouf', 'nicknames' => ['MS-07', 'MS-07B']],
    ['match' => ["z'gok", 'zgok'], 'canonical_hint' => "Z'Gok", 'nicknames' => ["Z'Gock", 'Zgok', 'MSM-07']],
    ['match' => ['acguy'], 'canonical_hint' => 'Acguy', 'nicknames' => ['MSM-04']],
    ['match' => ['gogg'], 'canonical_hint' => 'Gogg', 'nicknames' => ['MSM-03']],
    ['match' => ['dom tropen', 'domtropen'], 'canonical_hint' => 'Dom Tropen', 'nicknames' => ['Desert Dom', 'MS-09F']],
    ['match' => ['rick dom', 'rickdom'], 'canonical_hint' => 'Rick Dom', 'nicknames' => ['MS-09R']],
    ['match' => ['dom'], 'canonical_hint' => 'Dom', 'nicknames' => ['MS-09']],
    ['match' => ['gyan'], 'canonical_hint' => 'Gyan', 'nicknames' => ['YMS-15']],
    ['match' => ['gelgoog'], 'canonical_hint' => 'Gelgoog', 'nicknames' => ['MS-14', 'Gelgoog']],
    ['match' => ['zeong'], 'canonical_hint' => 'Zeong', 'nicknames' => ['MSN-02']],
    ['match' => ['kampfer', 'kämpfer'], 'canonical_hint' => 'Kämpfer', 'nicknames' => ['Kampfer', 'Kaempfer', 'MS-18E']],
    ['match' => ['gundam mk-ii', 'mk-ii'], 'canonical_hint' => 'Gundam Mk-II', 'nicknames' => ['Mk-II', 'Mk II', 'Mk2', 'RX-178']],
    ['match' => ['hyaku-shiki', 'hyakushiki'], 'canonical_hint' => 'Hyaku-Shiki', 'nicknames' => ['Hyakushiki', 'Hundred Shiki', 'MSN-00100']],
    ['match' => ['zeta gundam'], 'canonical_hint' => 'Zeta Gundam', 'nicknames' => ['Z Gundam', 'Zeta', 'MSZ-006']],
    ['match' => ['zz gundam'], 'canonical_hint' => 'ZZ Gundam', 'nicknames' => ['Double Zeta', 'Double Z', 'MSZ-010']],
    ['match' => ['qubeley'], 'canonical_hint' => 'Qubeley', 'nicknames' => ['AMX-004', 'Quebeley']],
    ['match' => ['hamma-hamma', 'hamma hamma'], 'canonical_hint' => 'Hamma-Hamma', 'nicknames' => ['Hamma Hamma', 'AMX-015']],
    ['match' => ['the o', 'the-o'], 'canonical_hint' => 'The O', 'nicknames' => ['The-O', 'PMX-003']],
    ['match' => ['palace-athene', 'palace athene'], 'canonical_hint' => 'Palace Athene', 'nicknames' => ['Palace-Athene', 'PMX-001']],
    ['match' => ['hi-nu gundam', 'hi nu gundam', 'hi-ν', 'hi-v gundam'], 'canonical_hint' => 'Hi-Nu Gundam', 'nicknames' => ['Hi-ν', 'Hi-V', 'HiV', 'RX-93-v2', 'RX-93-ν2', 'Hi Nu']],
    ['match' => ['^nu gundam$', ' nu gundam', 'ν gundam', 'νgundam', 'rx-93 nu'], 'canonical_hint' => 'Nu Gundam', 'nicknames' => ['ν Gundam', 'νGUNDAM', 'RX-93', 'RX-93 Nu'], 'regex' => true],
    ['match' => ['sazabi'], 'canonical_hint' => 'Sazabi', 'nicknames' => ['MSN-04']],
    ['match' => ['nightingale'], 'canonical_hint' => 'Nightingale', 'nicknames' => ['MSN-04 II', 'MSN-04-II']],
    ['match' => ['jegan'], 'canonical_hint' => 'Jegan', 'nicknames' => ['RGM-89']],
    ['match' => ['geara zulu', 'geara zuru'], 'canonical_hint' => 'Geara Zulu', 'nicknames' => ['Geara Zulu', 'AMS-129']],
    ['match' => ['geara doga'], 'canonical_hint' => 'Geara Doga', 'nicknames' => ['AMS-119']],
    ['match' => ['unicorn gundam'], 'canonical_hint' => 'Unicorn Gundam', 'nicknames' => ['RX-0', 'Unicorn', 'Destroy Mode', 'UC Gundam']],
    ['match' => ['banshee'], 'canonical_hint' => 'Banshee', 'nicknames' => ['RX-0[N]', 'Banshee Norn', 'Unicorn Banshee']],
    ['match' => ['phenex'], 'canonical_hint' => 'Phenex', 'nicknames' => ['RX-0[N] Phenex', 'Golden Unicorn', 'Unicorn Phenex']],
    ['match' => ['kshatriya'], 'canonical_hint' => 'Kshatriya', 'nicknames' => ['NZ-666']],
    ['match' => ['sinanju'], 'canonical_hint' => 'Sinanju', 'nicknames' => ['MSN-06S']],
    ['match' => ['delta plus'], 'canonical_hint' => 'Delta Plus', 'nicknames' => ['MSN-001A1']],
    ['match' => ['narrative gundam'], 'canonical_hint' => 'Narrative Gundam', 'nicknames' => ['Narrative', 'RX-9']],
    ['match' => ['xi gundam'], 'canonical_hint' => 'Xi Gundam', 'nicknames' => ['ξ Gundam', 'Xi', 'RX-105']],
    ['match' => ['penelope'], 'canonical_hint' => 'Penelope', 'nicknames' => ['RX-104FF']],
    ['match' => ['silver bullet'], 'canonical_hint' => 'Silver Bullet', 'nicknames' => ['RX-0 Silver Bullet']],
    ['match' => ['re-gz', 'regz'], 'canonical_hint' => 'Re-GZ', 'nicknames' => ['ReGZ', 'RGZ-91']],
    ['match' => ['moon gundam'], 'canonical_hint' => 'Moon Gundam', 'nicknames' => ['AMS-123X']],
    ['match' => ['psycho gundam'], 'canonical_hint' => 'Psycho Gundam', 'nicknames' => ['MRX-009', 'MRX-010']],
    ['match' => ['full armor gundam'], 'canonical_hint' => 'Full Armor Gundam', 'nicknames' => ['FA Gundam', 'Thunderbolt FA']],
    ['match' => ['perfect gundam'], 'canonical_hint' => 'Perfect Gundam', 'nicknames' => ['PF-78-1']],
    ['match' => ['gundam ez8', 'ez8'], 'canonical_hint' => 'Gundam Ez8', 'nicknames' => ['Ez8', 'RX-79[G] Ez-8']],
    ['match' => ['gundam ground type', 'ground type'], 'canonical_hint' => 'Gundam Ground Type', 'nicknames' => ['RX-79[G]', 'Ground Gundam']],
    ['match' => ['gp01fb', 'gp-01fb', 'gp01 fb', 'full burnern', 'full vernian', 'fullburnern'], 'canonical_hint' => 'GP01Fb Full Burnern', 'nicknames' => ['Full Burnern', 'Full Vernian', 'Fullburnern', 'Full Vernian Zephyranthes', 'Zephyranthes Full Burnern', 'GP-01Fb', 'GP01FB', 'GP01 Fb']],
    ['match' => ['gp01 zephyranthes', 'gp-01 gundam', 'zephyranthes'], 'canonical_hint' => 'GP01 Zephyranthes', 'nicknames' => ['GP-01', 'Zephyranthes', 'GP01']],
    ['match' => ['gp02', 'physalis'], 'canonical_hint' => 'GP02 Physalis', 'nicknames' => ['GP-02', 'Physalis']],
    ['match' => ['gp03'], 'canonical_hint' => 'GP03 Dendrobium', 'nicknames' => ['GP-03', 'Dendrobium', 'Stamen', 'Orchis']],
    ['match' => ['hazel'], 'canonical_hint' => 'Gundam Hazel / TR-1', 'nicknames' => ['Hazel', 'TR-1', 'RX-121']],
    ['match' => ['gaplant'], 'canonical_hint' => 'Gaplant', 'nicknames' => ['ORX-005', 'Hrairoo']],
    ['match' => ['byarlant'], 'canonical_hint' => 'Byarlant', 'nicknames' => ['RX-160']],
    ['match' => ['barzam'], 'canonical_hint' => 'Barzam', 'nicknames' => ['RX-178B']],
    ['match' => ['hi zack', 'hizack'], 'canonical_hint' => 'Hi-Zack', 'nicknames' => ['Hizack', 'RMS-106']],
    ['match' => ['marasai'], 'canonical_hint' => 'Marasai', 'nicknames' => ['RMS-108']],
    ['match' => ['messala'], 'canonical_hint' => 'Messala', 'nicknames' => ['PMX-000']],
    ['match' => ['bawoo'], 'canonical_hint' => 'Bawoo', 'nicknames' => ['AMX-107']],
    ['match' => ['dreissen'], 'canonical_hint' => 'Dreissen', 'nicknames' => ['AMX-011']],
    ['match' => ['doven wolf', 'döven'], 'canonical_hint' => 'Doven Wolf', 'nicknames' => ['Döven Wolf', 'AMX-014']],
    ['match' => ['gaza c', 'gaza-c'], 'canonical_hint' => 'Gaza C', 'nicknames' => ['AMX-003']],
    ['match' => ['methuss'], 'canonical_hint' => 'Methuss', 'nicknames' => ['MSA-005']],
    ['match' => ['nemo'], 'canonical_hint' => 'Nemo', 'nicknames' => ['MSA-003']],
    ['match' => ['gm command'], 'canonical_hint' => 'GM Command', 'nicknames' => ['RGM-79G', 'RGM-79GS']],
    ['match' => ['gm quel'], 'canonical_hint' => 'GM Quel', 'nicknames' => ['RGM-79Q']],
    ['match' => ['gm striker'], 'canonical_hint' => 'GM Striker', 'nicknames' => ['RGM-79FP']],
    ['match' => ['gm type c'], 'canonical_hint' => 'GM Type C', 'nicknames' => ['RGM-79C']],
    ['match' => ['rgm-79 gm', 'rgm-79 (g) gm'], 'canonical_hint' => 'GM', 'nicknames' => ['GM', 'RGM-79']],
    ['match' => ['ball'], 'canonical_hint' => 'Ball', 'nicknames' => ['RB-79']],
    ['match' => ['jagd doga'], 'canonical_hint' => 'Jagd Doga', 'nicknames' => ['AMS-119K']],
    ['match' => ['rezel', 'rezel'], 'canonical_hint' => 'ReZel', 'nicknames' => ['RGZ-95']],
    ['match' => ['stark jegan'], 'canonical_hint' => 'Stark Jegan', 'nicknames' => ['RGM-89S']],
    ['match' => ['anquesha', 'anksha'], 'canonical_hint' => 'Anksha', 'nicknames' => ['RAS-96']],
    ['match' => ['gustav karl'], 'canonical_hint' => 'Gustav Karl', 'nicknames' => ['RGM-96X']],
    ['match' => ['efreet'], 'canonical_hint' => 'Efreet', 'nicknames' => ['MS-08TX']],
    ['match' => ['juaggu'], 'canonical_hint' => 'Juaggu', 'nicknames' => ['MSM-04G']],
    ['match' => ['zogok'], 'canonical_hint' => 'Zogok', 'nicknames' => ['MSM-08']],
    ['match' => ['zock'], 'canonical_hint' => 'Zock', 'nicknames' => ['MSM-10']],
    ['match' => ['hambrabi'], 'canonical_hint' => 'Hambrabi', 'nicknames' => ['RX-139']],
    ['match' => ['rick dias'], 'canonical_hint' => 'Rick Dias', 'nicknames' => ['RMS-099']],
    ['match' => ['fazz'], 'canonical_hint' => 'FAZZ', 'nicknames' => ['FA-010A', 'Full Armor ZZ']],
    ['match' => ['ex-s gundam'], 'canonical_hint' => 'Ex-S Gundam', 'nicknames' => ['Ex-S', 'MSA-0011']],
    ['match' => ['delta gundam'], 'canonical_hint' => 'Delta Gundam', 'nicknames' => ['MSN-001']],
    ['match' => ['tristan'], 'canonical_hint' => 'Tristan', 'nicknames' => ['AN-01']],

    // Wing / EW
    ['match' => ['wing gundam zero'], 'canonical_hint' => 'Wing Gundam Zero', 'nicknames' => ['Wing Zero', 'XXXG-00W0', 'Wing Zero Custom']],
    ['match' => ['wing gundam fenice', 'fenice'], 'canonical_hint' => 'Wing Gundam Fenice', 'nicknames' => ['Fenice', 'Fenice Rinascita']],
    ['match' => ['^wing gundam$', 'wing gundam ver', 'xxxg-01w wing'], 'canonical_hint' => 'Wing Gundam', 'nicknames' => ['XXXG-01W'], 'regex' => true],
    ['match' => ['deathscythe'], 'canonical_hint' => 'Deathscythe', 'nicknames' => ['Death Scythe', 'XXXG-01D', 'Scythe']],
    ['match' => ['heavyarms'], 'canonical_hint' => 'Heavyarms', 'nicknames' => ['Heavy Arms', 'XXXG-01H']],
    ['match' => ['sandrock'], 'canonical_hint' => 'Sandrock', 'nicknames' => ['Sand Rock', 'XXXG-01SR']],
    ['match' => ['shenlong'], 'canonical_hint' => 'Shenlong Gundam', 'nicknames' => ['Shen Long', 'XXXG-01S']],
    ['match' => ['altron'], 'canonical_hint' => 'Altron Gundam', 'nicknames' => ['Altron', 'XXXG-01S2', 'Nataku']],
    ['match' => ['epyon'], 'canonical_hint' => 'Epyon', 'nicknames' => ['OZ-13MS', 'Gundam Epyon']],
    ['match' => ['tallgeese'], 'canonical_hint' => 'Tallgeese', 'nicknames' => ['Tall Geese', 'OZ-00MS']],
    ['match' => ['^leo$', ' leo$', '^leo '], 'canonical_hint' => 'Leo', 'nicknames' => ['OZ-06MS'], 'regex' => true],
    // G Gundam
    ['match' => ['god gundam'], 'canonical_hint' => 'God Gundam', 'nicknames' => ['Burning Gundam', 'GF13-017NJII', 'Kami Gundam']],
    ['match' => ['shining gundam'], 'canonical_hint' => 'Shining Gundam', 'nicknames' => ['GF13-017NJ']],
    ['match' => ['master gundam'], 'canonical_hint' => 'Master Gundam', 'nicknames' => ['GF13-001NHII']],
    ['match' => ['nobell gundam', 'nobel gundam'], 'canonical_hint' => 'Nobel Gundam', 'nicknames' => ['Nobell', 'GF13-050NSW']],

    // SEED / Destiny / Freedom / Astray
    ['match' => ['strike freedom'], 'canonical_hint' => 'Strike Freedom Gundam', 'nicknames' => ['SF', 'ZGMF-X20A', 'Strike Freedom']],
    ['match' => ['freedom gundam'], 'canonical_hint' => 'Freedom Gundam', 'nicknames' => ['ZGMF-X10A', 'Freedom']],
    ['match' => ['infinite justice'], 'canonical_hint' => 'Infinite Justice Gundam', 'nicknames' => ['IJ', 'ZGMF-X19A']],
    ['match' => ['immortal justice'], 'canonical_hint' => 'Immortal Justice Gundam', 'nicknames' => ['ZGMF-X19102']],
    ['match' => ['justice gundam'], 'canonical_hint' => 'Justice Gundam', 'nicknames' => ['ZGMF-X09A']],
    ['match' => ['destiny gundam'], 'canonical_hint' => 'Destiny Gundam', 'nicknames' => ['ZGMF-X42S', 'Destiny']],
    ['match' => ['strike gundam'], 'canonical_hint' => 'Strike Gundam', 'nicknames' => ['GAT-X105', 'Aile Strike', 'Sword Strike', 'Launcher Strike']],
    ['match' => ['strike rouge'], 'canonical_hint' => 'Strike Rouge', 'nicknames' => ['MBF-02', 'Rouge']],
    ['match' => ['strike noir'], 'canonical_hint' => 'Strike Noir Gundam', 'nicknames' => ['Noir', 'GAT-X105E']],
    ['match' => ['aegis gundam'], 'canonical_hint' => 'Aegis Gundam', 'nicknames' => ['GAT-X303']],
    ['match' => ['blitz gundam'], 'canonical_hint' => 'Blitz Gundam', 'nicknames' => ['GAT-X207']],
    ['match' => ['buster gundam'], 'canonical_hint' => 'Buster Gundam', 'nicknames' => ['GAT-X103']],
    ['match' => ['duel gundam'], 'canonical_hint' => 'Duel Gundam', 'nicknames' => ['GAT-X102', 'Assault Shroud']],
    ['match' => ['forbidden gundam'], 'canonical_hint' => 'Forbidden Gundam', 'nicknames' => ['GAT-X252']],
    ['match' => ['raider gundam'], 'canonical_hint' => 'Raider Gundam', 'nicknames' => ['GAT-X370']],
    ['match' => ['providence'], 'canonical_hint' => 'Providence Gundam', 'nicknames' => ['ZGMF-X13A']],
    ['match' => ['legend gundam'], 'canonical_hint' => 'Legend Gundam', 'nicknames' => ['ZGMF-X666S']],
    ['match' => ['force impulse'], 'canonical_hint' => 'Force Impulse Gundam', 'nicknames' => ['Impulse', 'ZGMF-X56S']],
    ['match' => ['sword impulse'], 'canonical_hint' => 'Sword Impulse Gundam', 'nicknames' => ['ZGMF-X56S/β']],
    ['match' => ['akatsuki'], 'canonical_hint' => 'Akatsuki Gundam', 'nicknames' => ['Oowashi', 'Shiranui', 'ORB-01']],
    ['match' => ['stargazer'], 'canonical_hint' => 'Stargazer Gundam', 'nicknames' => ['GSX-401FW']],
    ['match' => ['eclipse gundam'], 'canonical_hint' => 'Eclipse Gundam', 'nicknames' => ['MVF-X08']],
    ['match' => ['astray red frame'], 'canonical_hint' => 'Astray Red Frame', 'nicknames' => ['Red Frame', 'MBF-P02', 'Red Frame Kai', 'Red Frame Revise']],
    ['match' => ['astray blue frame'], 'canonical_hint' => 'Astray Blue Frame', 'nicknames' => ['Blue Frame', 'MBF-P03']],
    ['match' => ['astray gold frame', 'amatsu mina'], 'canonical_hint' => 'Astray Gold Frame Amatsu Mina', 'nicknames' => ['Gold Frame', 'Amatsu Mina', 'MBF-P01-Re2']],
    ['match' => ['astray turn red'], 'canonical_hint' => 'Astray Turn Red', 'nicknames' => ['Turn Red', 'MBF-02VV']],
    ['match' => ['sengoku astray'], 'canonical_hint' => 'Sengoku Astray Gundam', 'nicknames' => ['Sengoku Astray']],
    ['match' => ['lightning gundam'], 'canonical_hint' => 'Lightning Gundam', 'nicknames' => ['LG']],
    ['match' => ['build strike'], 'canonical_hint' => 'Build Strike', 'nicknames' => ['Build Strike Full Package']],

    // 00
    ['match' => ['00 raiser', 'oo-raiser', 'oo raiser'], 'canonical_hint' => '00 Raiser', 'nicknames' => ['Double O Raiser', '00Raiser', 'GN-0000+GNR-010']],
    ['match' => ['00 gundam', 'oo gundam'], 'canonical_hint' => '00 Gundam', 'nicknames' => ['Double O', 'OO Gundam', 'GN-0000', '00']],
    ['match' => ['qan[t]', 'qant', 'quanta'], 'canonical_hint' => 'Qan[T]', 'nicknames' => ['Quanta', 'Qant', 'GNT-0000', '00 Qan[T]']],
    ['match' => ['exia'], 'canonical_hint' => 'Gundam Exia', 'nicknames' => ['Exia', 'GN-001', 'Exia Repair', 'Exia Repair II']],
    ['match' => ['dynames'], 'canonical_hint' => 'Gundam Dynames', 'nicknames' => ['Dynames', 'GN-002']],
    ['match' => ['kyrios'], 'canonical_hint' => 'Gundam Kyrios', 'nicknames' => ['Kyrios', 'GN-003']],
    ['match' => ['virtue'], 'canonical_hint' => 'Gundam Virtue', 'nicknames' => ['Virtue', 'Nadleeh', 'GN-005']],
    ['match' => ['seravee'], 'canonical_hint' => 'Seravee', 'nicknames' => ['GN-008']],
    ['match' => ['seraphim'], 'canonical_hint' => 'Seraphim Gundam', 'nicknames' => ['GN-009']],
    ['match' => ['cherudim'], 'canonical_hint' => 'Cherudim Gundam', 'nicknames' => ['GN-006']],
    ['match' => ['arios'], 'canonical_hint' => 'Arios Gundam', 'nicknames' => ['GN-007']],
    ['match' => ['gn-x', 'gnx'], 'canonical_hint' => 'GN-X', 'nicknames' => ['GNX']],
    ['match' => ['arche gundam'], 'canonical_hint' => 'Arche Gundam', 'nicknames' => ['GNW-20000']],
    ['match' => ['reborns'], 'canonical_hint' => 'Reborns Gundam', 'nicknames' => ['CB-0000G/C']],
    ['match' => ['0 gundam'], 'canonical_hint' => '0 Gundam', 'nicknames' => ['GN-000', 'Zero Gundam']],
    ['match' => ['throne eins'], 'canonical_hint' => 'Throne Eins', 'nicknames' => ['GNW-001']],
    ['match' => ['astræa', 'astrae'], 'canonical_hint' => 'Astraea', 'nicknames' => ['GNX Astraea', 'GNY-001']],
    ['match' => ['00 sky', 'oo sky'], 'canonical_hint' => '00 Sky', 'nicknames' => ['Double O Sky']],
    ['match' => ['susanowo'], 'canonical_hint' => 'Susanowo', 'nicknames' => ['GNX-Y901TW']],
    ['match' => ['graham', 'union flag'], 'canonical_hint' => "Graham's Flag", 'nicknames' => ['Union Flag', 'Over Flag']],

    // IBO
    ['match' => ['barbatos'], 'canonical_hint' => 'Gundam Barbatos', 'nicknames' => ['Barbatos', 'Lupus', 'Lupus Rex', 'ASW-G-08']],
    ['match' => ['gusion'], 'canonical_hint' => 'Gusion Rebake', 'nicknames' => ['Gusion', 'ASW-G-11']],
    ['match' => ['kimaris'], 'canonical_hint' => 'Kimaris Vidar', 'nicknames' => ['Kimaris', 'ASW-G-66']],
    ['match' => ['vidar'], 'canonical_hint' => 'Gundam Vidar', 'nicknames' => ['ASW-G-XX']],
    ['match' => ['bael'], 'canonical_hint' => 'Gundam Bael', 'nicknames' => ['ASW-G-01']],
    ['match' => ['astaroth'], 'canonical_hint' => 'Gundam Astaroth', 'nicknames' => ['EB-06/tc']],
    ['match' => ['helmwige'], 'canonical_hint' => 'Helmwige Reincar', 'nicknames' => ['ASW-G-35']],
    ['match' => ['man rodi'], 'canonical_hint' => 'Man Rodi', 'nicknames' => ['EB-06']],
    ['match' => ['graze'], 'canonical_hint' => 'Graze', 'nicknames' => ['EB-06']],
    ['match' => ['reginlaze'], 'canonical_hint' => 'Reginlaze', 'nicknames' => ['EB-08']],
    ['match' => ['hyakuren'], 'canonical_hint' => 'Hyakuren', 'nicknames' => ['ASW-G-TT']],
    ['match' => ['hyakuri'], 'canonical_hint' => 'Hyakuri', 'nicknames' => ['ASW-G-64']],
    ['match' => ['hashmal'], 'canonical_hint' => 'Hashmal', 'nicknames' => ['Mobile Armor Hashmal']],
    ['match' => ['ryusei-go', 'ryusei go'], 'canonical_hint' => 'Ryusei-Go', 'nicknames' => ['Graze Custom II']],

    // Witch from Mercury
    ['match' => ['aerial'], 'canonical_hint' => 'Gundam Aerial', 'nicknames' => ['Aerial', 'Aerial Rebuild', 'XVX-016']],
    ['match' => ['lfrith thorn'], 'canonical_hint' => 'Gundam Lfrith Thorn', 'nicknames' => ['Lfrith Thorn', 'XGF-02']],
    ['match' => ['lfrith ur'], 'canonical_hint' => 'Gundam Lfrith UR', 'nicknames' => ['Lfrith Ur']],
    ['match' => ['lfrith'], 'canonical_hint' => 'Gundam Lfrith', 'nicknames' => ['Lfrith', 'XGF-02']],
    ['match' => ['calibarn'], 'canonical_hint' => 'Gundam Calibarn', 'nicknames' => ['Calibarn', 'X-EX01']],
    ['match' => ['pharact'], 'canonical_hint' => 'Gundam Pharact', 'nicknames' => ['Pharact', 'FP/A-77']],
    ['match' => ['schwarzette'], 'canonical_hint' => 'Gundam Schwarzette', 'nicknames' => ['Schwarzette', 'MD-0064']],
    ['match' => ['michaelis'], 'canonical_hint' => 'Michaelis', 'nicknames' => ['CFK-029']],
    ['match' => ['darilbalde'], 'canonical_hint' => 'Darilbalde', 'nicknames' => ['MD-0031']],
    ['match' => ['demi trainer'], 'canonical_hint' => 'DEMI Trainer', 'nicknames' => ['Demmi Trainer', 'MSJ-121']],
    ['match' => ['demi barding'], 'canonical_hint' => 'DEMI Barding', 'nicknames' => ['MSJ-121 Demi Barding']],
    ['match' => ['dilanza'], 'canonical_hint' => 'Dilanza', 'nicknames' => ['MD-0032']],
    ['match' => ['beguir-beu', 'beguir-beu'], 'canonical_hint' => 'Beguir-Beu', 'nicknames' => ['Beguir BEU', 'CEK-040']],
    ['match' => ['beguir-pente'], 'canonical_hint' => 'Beguir-Pente', 'nicknames' => ['CEK-077']],
    ['match' => ['heindree'], 'canonical_hint' => 'Heindree', 'nicknames' => ['Heindree Sturm']],
    ['match' => ['zowort heavy'], 'canonical_hint' => 'Zowort Heavy', 'nicknames' => ['Heavy Zowort']],
    ['match' => ['zowort'], 'canonical_hint' => 'Zowort', 'nicknames' => ['Zowort']],
    ['match' => ['tickbalang'], 'canonical_hint' => 'Tickbalang', 'nicknames' => ['FP/A-77ms']],
    ['match' => ['gundvolva', 'gundvölva'], 'canonical_hint' => 'Gundvölva', 'nicknames' => ['Gundvolva']],

    // Crossbone / F91 / Victory / X / AGE / G-Self / GQuX
    ['match' => ['crossbone full cloth', 'cross bone gundam x1 full cloth', 'full cloth'], 'canonical_hint' => 'Crossbone Full Cloth', 'nicknames' => ['Full Cloth', 'X1 Full Cloth']],
    ['match' => ['cross bone gundam x1', 'crossbone gundam x1'], 'canonical_hint' => 'Crossbone Gundam X1', 'nicknames' => ['Crossbone X1', 'XM-X1', 'X1']],
    ['match' => ['cross bone gundam maou', 'crossbone gundam maou', 'maou'], 'canonical_hint' => 'Crossbone Maou', 'nicknames' => ['Maou', 'Demon King Crossbone']],
    ['match' => ['gundam f91', 'f91'], 'canonical_hint' => 'Gundam F91', 'nicknames' => ['F91', 'Formula 91', 'F.91']],
    ['match' => ['v2 gundam', 'v2 assault'], 'canonical_hint' => 'V2 Gundam', 'nicknames' => ['Victory 2', 'LM314V21']],
    ['match' => ['v gundam', 'victory'], 'canonical_hint' => 'V Gundam', 'nicknames' => ['Victory Gundam', 'LM312V04']],
    ['match' => ['gundam x$', '^gundam x ', ' gundam x '], 'canonical_hint' => 'Gundam X', 'nicknames' => ['GX', 'Double X', 'GX-9900', 'GX-9901'], 'regex' => true],
    ['match' => ['turn a gundam'], 'canonical_hint' => 'Turn A Gundam', 'nicknames' => ['∀ Gundam', 'Turn-A', 'Forall', 'Mustache Gundam', 'White Doll', 'White Mustache', 'WD-M01']],
    ['match' => ['gundam age-1', 'age-1'], 'canonical_hint' => 'Gundam AGE-1', 'nicknames' => ['AGE-1', 'AGE1']],
    ['match' => ['gundam age-2', 'age-2'], 'canonical_hint' => 'Gundam AGE-2', 'nicknames' => ['AGE-2', 'Double Bullet']],
    ['match' => ['gundam age-3', 'age-3'], 'canonical_hint' => 'Gundam AGE-3', 'nicknames' => ['AGE-3', 'Fortress', 'Orbital']],
    ['match' => ['age-fx', 'age fx'], 'canonical_hint' => 'Gundam AGE-FX', 'nicknames' => ['AGE-FX']],
    ['match' => ['ageii magnum', 'age ii magnum'], 'canonical_hint' => 'Gundam Ageii Magnum', 'nicknames' => ['AGEII Magnum', 'Age II Magnum']],
    ['match' => ['ghirarga'], 'canonical_hint' => 'Ghirarga', 'nicknames' => ['xvm-zgc']],
    ['match' => ['legilis'], 'canonical_hint' => 'Gundam Legilis', 'nicknames' => ['xvm-fzc']],
    ['match' => ['g-self', 'g self'], 'canonical_hint' => 'Gundam G-Self', 'nicknames' => ['G-Self', 'YG-111']],
    ['match' => ['gquuuuuux'], 'canonical_hint' => 'GQuuuuuuX', 'nicknames' => ['GQuX', 'Gquuuuuux', 'GQ']],
    ['match' => ['red gundam'], 'canonical_hint' => 'Red Gundam', 'nicknames' => ['GQuX Red']],
    ['match' => ['white gundam'], 'canonical_hint' => 'White Gundam', 'nicknames' => ['GQuX White']],
    ['match' => ['gfred', 'g fred'], 'canonical_hint' => 'GFreD', 'nicknames' => ['G-FReD']],

    // Build / BB / misc nicknames
    ['match' => ['beargguy'], 'canonical_hint' => 'Beargguy', 'nicknames' => ['Beargguy III', 'Petitgguy family']],
    ['match' => ['musha gundam'], 'canonical_hint' => 'Musha Gundam', 'nicknames' => ['BB Musha']],
    ['match' => ['versal knight'], 'canonical_hint' => 'Versal Knight Gundam', 'nicknames' => ['Versal Knight', 'Legend BB Versal']],
    ['match' => ['full armor knight'], 'canonical_hint' => 'Full Armor Knight Gundam', 'nicknames' => ['FA Knight Gundam', 'Full Armor Knight']],
    ['match' => ['knight gundam'], 'canonical_hint' => 'Knight Gundam', 'nicknames' => ['BB Knight', 'Legend BB Knight']],
    ['match' => ['command gundam'], 'canonical_hint' => 'Command Gundam', 'nicknames' => ['BB Command']],

    // Extra catalog fills (spoken / shorthand customers type)
    ['match' => ["char's gelgoog", 'chars gelgoog'], 'canonical_hint' => "Char's Gelgoog", 'nicknames' => ["Char's Gelgoog", 'MS-14S']],
    ['match' => ['gelgoog marine', 'cima'], 'canonical_hint' => 'Gelgoog Marine Cima', 'nicknames' => ['Cima Gelgoog', 'Gelgoog Marine']],
    ['match' => ['gelgoog canon', 'gelgoog cannon'], 'canonical_hint' => 'Gelgoog Cannon', 'nicknames' => ['Gelgoog Cannon', 'MS-14C']],
    ['match' => ['geara zuru', 'geara zulu'], 'canonical_hint' => 'Geara Zulu', 'nicknames' => ['Geara Zulu', 'AMS-129']],
    ['match' => ['shi-ve', 'shive'], 'canonical_hint' => 'Shi-ve.A', 'nicknames' => ['Shi-ve', 'Shive', 'Black Knight Shi-ve']],
    ['match' => ['cal-re', 'calre'], 'canonical_hint' => 'Cal-re.A', 'nicknames' => ['Cal-re', 'Calre', 'Black Knight Cal-re']],
    ['match' => ['rud-ro', 'rudro'], 'canonical_hint' => 'Rud-ro.A', 'nicknames' => ['Rud-ro', 'Rudro', 'Black Knight Rud-ro']],
    ['match' => ['jegan'], 'canonical_hint' => 'Jegan', 'nicknames' => ['RGM-89']],
    ['match' => ['gyan strom'], 'canonical_hint' => 'Gyan Strom', 'nicknames' => ['Gyan Strom']],
    ['match' => ['^gyan$', ' yms-15 gyan', 'yms-15'], 'canonical_hint' => 'Gyan', 'nicknames' => ['YMS-15'], 'regex' => true],
    ['match' => ['super gundam'], 'canonical_hint' => 'Super Gundam', 'nicknames' => ['FXA-05D', 'G-Defenser combo']],
    ['match' => ['build strike'], 'canonical_hint' => 'Build Strike', 'nicknames' => ['Build Strike Full Package', 'RG Build Strike']],
    ['match' => ['gm sniper'], 'canonical_hint' => 'GM Sniper', 'nicknames' => ['Sniper GM', 'RGM-79SP']],
    ['match' => ['huckebein', 'hückebein'], 'canonical_hint' => 'Huckebein', 'nicknames' => ['Huckebein', 'PTX-08R']],
    ['match' => ['baund-doc', 'baund doc'], 'canonical_hint' => 'Baund Doc', 'nicknames' => ['Baund-Doc', 'AMX-117']],
    ['match' => ['bolinoak'], 'canonical_hint' => 'Bolinoak-Sammahn', 'nicknames' => ['Bolinoak', 'Sammahn']],
    ['match' => ['astray red frame kai'], 'canonical_hint' => 'Astray Red Frame Kai', 'nicknames' => ['Red Frame Kai']],
    ['match' => ['astray red frame revise'], 'canonical_hint' => 'Astray Red Frame Revise', 'nicknames' => ['Red Frame Revise']],
    ['match' => ['dom / rickdom', 'dom / rick'], 'canonical_hint' => 'Dom / Rick Dom', 'nicknames' => ['Dom Rick Dom set', 'MS-09 set']],
    ['match' => ['duel blitz'], 'canonical_hint' => 'Duel Blitz Gundam', 'nicknames' => ['Duel Blitz']],
    ['match' => ['gnt-0000', '00 qan'], 'canonical_hint' => 'GNT-0000 Qan[T]', 'nicknames' => ['Qan[T]', 'Quanta', 'Qant']],
    ['match' => ['endymion'], 'canonical_hint' => 'GQuuuuuuX Endymion', 'nicknames' => ['Endymion', 'GQ Endymion']],
    ['match' => ['kampfer amazing'], 'canonical_hint' => 'Kampfer Amazing', 'nicknames' => ['Amazing Kampfer']],
    ['match' => ['zaku amazing'], 'canonical_hint' => 'Zaku Amazing', 'nicknames' => ['Amazing Zaku']],
    ['match' => ['star winning'], 'canonical_hint' => 'Star Winning Gundam', 'nicknames' => ['Star Winning']],
    ['match' => ['transient gundam'], 'canonical_hint' => 'Transient Gundam', 'nicknames' => ['Transient']],
    ['match' => ['gundam leopard'], 'canonical_hint' => 'Gundam Leopard', 'nicknames' => ['Leopard', 'X-220']],
    ['match' => ['gunleon'], 'canonical_hint' => 'Gunleon', 'nicknames' => ['Gun-Leon']],
    ['match' => ['gundam zagan'], 'canonical_hint' => 'Gundam Zagan', 'nicknames' => ['Zagan']],
    ['match' => ['gundam ex (rfv)', 'gundam ex '], 'canonical_hint' => 'Gundam EX', 'nicknames' => ['Gundam EX', 'RFV Gundam']],
    ['match' => ['airmaster'], 'canonical_hint' => 'Gundam Airmaster', 'nicknames' => ['Airmaster', 'GX-9901-DX']],
    ['match' => ['qubeley'], 'canonical_hint' => 'Qubeley', 'nicknames' => ['AMX-004', 'Quebeley']],
];

function labelKey(string $s): string
{
    $s = mb_strtolower($s);
    $s = str_replace(['’', "'"], '', $s);

    return preg_replace('/[^a-z0-9]+/u', '', $s) ?? $s;
}

/** Prefer longer / more specific dictionary matches first */
usort($dictionary, static fn (array $a, array $b): int => strlen(implode('|', $b['match'])) <=> strlen(implode('|', $a['match'])));

$claimed = [];
$results = [];

foreach ($dictionary as $entry) {
    $useRegex = ($entry['regex'] ?? false) === true;
    $matchedLabel = null;
    foreach ($catalogLabels as $label) {
        $ckTry = labelKey($label);
        if (isset($claimed[$ckTry])) {
            continue;
        }
        $lk = mb_strtolower($label);
        foreach ($entry['match'] as $needle) {
            $n = mb_strtolower($needle);
            if ($n === '') {
                continue;
            }
            $hit = false;
            if ($useRegex) {
                $hit = preg_match('/'.$n.'/iu', $lk) === 1;
            } else {
                $hit = str_contains($lk, $n);
            }
            if ($hit) {
                $matchedLabel = $label;
                break 2;
            }
        }
    }
    if ($matchedLabel === null) {
        continue;
    }
    $ck = labelKey($matchedLabel);
    $claimed[$ck] = true;

    // Drop nicknames that are just case/spacing variants of the catalog label itself
    $labelNorm = labelKey($matchedLabel);
    $nicks = [];
    foreach ($entry['nicknames'] as $nick) {
        if (labelKey($nick) === $labelNorm) {
            continue;
        }
        $nicks[] = $nick;
    }
    $nicks = array_values(array_unique($nicks));
    if ($nicks === []) {
        continue;
    }

    $results[] = [
        'catalog' => $matchedLabel,
        'hint' => $entry['canonical_hint'],
        'nicknames' => $nicks,
    ];
}

usort($results, static fn (array $a, array $b): int => strcasecmp($a['catalog'], $b['catalog']));

$lines = [];
$lines[] = 'SAME-SUIT nicknames / alt names for catalog mobile suits';
$lines[] = 'Rule: related-but-different suits are NOT merged (Nu≠Hi-Nu, Freedom≠Strike Freedom, Unicorn≠Banshee≠Phenex, etc.)';
$lines[] = '';

foreach ($results as $i => $row) {
    $n = $i + 1;
    $lines[] = sprintf('%3d. %s', $n, $row['catalog']);
    $lines[] = '     also: '.implode(' / ', $row['nicknames']);
}

$withNicks = count($results);
$without = count($catalogLabels) - count($claimed);
$lines[] = '';
$lines[] = 'TOTAL_CATALOG_MS='.count($catalogLabels);
$lines[] = 'MS_WITH_KNOWN_NICKNAMES='.$withNicks;
$lines[] = 'MS_NO_EXTRA_NICKNAME_FOUND='.(count($catalogLabels) - $withNicks);
$lines[] = 'NOTE=Research dictionary matched against catalog labels; not every kit has a distinct fan/customer nickname.';

$out = implode(PHP_EOL, $lines).PHP_EOL;
file_put_contents(storage_path('app/ms-nicknames-research.txt'), $out);
echo $out;
