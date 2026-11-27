<?php

declare(strict_types=1);

namespace App\Support\Products;

final class ProductManufacturerNormalizer
{
    /**
     * This is deliberately explicit. Unknown values require review before public use.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'BANDAI SPIRITS' => 'Bandai Spirits',
        'BANDAI HOBBY' => 'Bandai Spirits',
        'BANDAI' => 'Bandai Spirits',
        'GOOD SMILE COMPANY' => 'Good Smile Company',
        'GSC' => 'Good Smile Company',
        'KOTOBUKIYA' => 'Kotobukiya',
        'GSI CREOS' => 'GSI Creos',
        'MR HOBBY' => 'GSI Creos',
        'MR SUPER CLEAR' => 'GSI Creos',
        'MR.SUPER CLEAR' => 'GSI Creos',
        'MR SURFACER' => 'GSI Creos',
        'HASEGAWA' => 'Hasegawa',
        'MECHATROWEGO' => 'Hasegawa',
        'CCS TOYS' => 'CCS Toys',
        'CCS EVANGELION' => 'CCS Toys',
        'ROSADOPROJECT' => 'Rosa Project',
        'ROSA PROJECT' => 'Rosa Project',
        'SNAA' => 'SNAA',
        'CANG-TOYS' => 'Cang-Toys',
        'CANG TOYS' => 'Cang-Toys',
        'CANGDAO' => 'CangDao',
        'MOTOR NUCLEAR' => 'Motor Nuclear',
        'NONZERO STUDIO' => 'Nonzero Studio',
        'HEMOXIAN' => 'Hemoxian',
        'GM MODEL' => 'GM Model',
        'EDDAS TECHNOLOGY' => 'Eddas Technology',
        'CAESAR WORKS' => 'Caesar Works',
        'MECHA CORE INDUSTRY' => 'Mecha Core Industry',
        'QIANQIU SHANG' => 'Qianqiu Shang',
        'BLACK TROJAN' => 'Black Trojan',
        'SHENGGE' => 'Shengge',
        'VIENTIANE FUSION' => 'Vientiane Fusion',
        'YILICHUANGWAN' => 'YiLiChuangWan',
        'PLAYCLUB' => 'PlayClub',
        'ROBOX ANIMATION' => 'Robox Animation',
        'IN ERA' => 'IN ERA+',
        'IN ERA+' => 'IN ERA+',
        'INFINITY NOVA' => 'IN ERA+',
        'COLD STEEL POWER' => 'Cold Steel Power',
        'SWORD OF RAGE' => 'Cold Steel Power',
        'FROZEN METAL' => 'Cold Steel Power',
        'STEDI' => 'Stedi',
        'DSPIAE' => 'Dspiae',
        'G-REWORK' => 'G-Rework',
        'GREWORK' => 'G-Rework',
        'WAVE' => 'Wave',
        'TAMASHII NATIONS' => 'Tamashii Nations',
        'KADOKAWA' => 'Kadokawa',
        'MEGAHOUSE' => 'MegaHouse',
        '52TOYS' => '52TOYS',
        'DODOWO' => 'DODOWO',
        'S-FIRE' => 'S-FIRE',
        'BELLFINE' => 'BellFine',
        'MOSHOWTOYS' => 'MOSHOWTOYS',
    ];

    public static function normalize(?string $manufacturer): ?string
    {
        $manufacturer = is_string($manufacturer)
            ? trim(preg_replace('/\s+/u', ' ', $manufacturer) ?? $manufacturer)
            : '';
        if ($manufacturer === '') {
            return null;
        }

        return self::ALIASES[mb_strtoupper($manufacturer)] ?? null;
    }

    /**
     * Used by taxonomy derivation to keep inference and public normalization in sync.
     *
     * @return array<string, string>
     */
    public static function aliases(): array
    {
        return self::ALIASES;
    }
}
