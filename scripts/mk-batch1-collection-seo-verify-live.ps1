$ErrorActionPreference = 'Stop'

$expected = @{
    'entry-grade-eg' = @{
        title = 'Entry Grade Gundam Model Kits & Gunpla | Operation V Studio'
        desc = "Shop Entry Grade Gundam model kits and Gunpla online`u2014beginner-friendly builds with shipping across Canada and pickup in Montreal."
        h1 = 'Entry Grade'
    }
    'high-grade-hg' = @{
        title = 'HG Gundam Model Kits & High Grade Gunpla | Operation V Studio'
        desc = 'Shop HG Gundam model kits and High Grade Gunpla in 1/144 scale across popular series. Canada-wide shipping and Montreal pickup from Operation V Studio.'
        h1 = 'High Grade (HG)'
    }
    'real-grade-rg' = @{
        title = 'RG Gundam Model Kits & Real Grade Gunpla | Operation V Studio'
        desc = 'Shop RG Gundam model kits and Real Grade Gunpla with detailed 1/144 builds from popular series. Canada-wide shipping and Montreal pickup.'
        h1 = 'Real Grade (RG)'
    }
    'master-grade-mg' = @{
        title = 'MG Gundam Model Kits & Master Grade Gunpla | Operation V Studio'
        desc = 'Shop MG Gundam model kits and Master Grade Gunpla, including 1/100 builds and Ver.Ka releases. Canada-wide shipping and Montreal pickup.'
        h1 = 'Master Grade (MG)'
    }
    'perfect-grade-pg' = @{
        title = 'PG Gundam Model Kits & Perfect Grade Gunpla | Operation V Studio'
        desc = 'Shop PG Gundam model kits and Perfect Grade Gunpla in 1/60 scale, including PG Unleashed. Canada-wide shipping and Montreal pickup.'
        h1 = 'Perfect Grade (PG)'
    }
    'sd-gundam' = @{
        title = 'SD Gundam Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop SD Gundam model kits and Gunpla, including EX-Standard, Cross Silhouette, BB Senshi and SDW Heroes. Shipping across Canada; Montreal pickup.'
        h1 = 'SD Gundam'
    }
    'gundam-universal-century' = @{
        title = 'Universal Century Gundam Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop Universal Century Gundam model kits and Gunpla across HG, RG, MG and more, from Mobile Suit Gundam to Unicorn. Canada-wide shipping.'
        h1 = 'Gundam Universal Century'
    }
    'gundam-seed' = @{
        title = 'Gundam SEED Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop Gundam SEED and SEED Destiny model kits and Gunpla across HGCE, RG, MG and more. Canada-wide shipping and Montreal pickup.'
        h1 = 'Gundam SEED'
    }
    'gundam-wing' = @{
        title = 'Gundam Wing Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop Gundam Wing and Endless Waltz model kits and Gunpla across EG, HG, RG, MG and more. Canada-wide shipping and Montreal pickup.'
        h1 = 'Gundam Wing'
    }
    'gundam-00' = @{
        title = 'Gundam 00 Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop Gundam 00 model kits and Gunpla across HG, RG, MG, MGSD and more, including Exia and 00 Raiser. Canada-wide shipping.'
        h1 = 'Gundam 00'
    }
    'gundam-witch-from-mercury' = @{
        title = 'Witch from Mercury Model Kits & Gunpla | Operation V Studio'
        desc = 'Shop Witch from Mercury model kits and Gunpla, including Gundam Aerial, Calibarn and more. Canada-wide shipping and Montreal pickup.'
        h1 = 'Gundam The Witch from Mercury'
    }
    '30-minutes-missions' = @{
        title = '30 Minutes Missions (30MM) Model Kits | Operation V Studio'
        desc = 'Shop Bandai 30 Minutes Missions (30MM) model kits, option parts and weapons for customizable 1/144 mecha builds. Shipping across Canada.'
        h1 = '30 Minutes Missions'
    }
    '30-minutes-sisters' = @{
        title = '30 Minutes Sisters (30MS) Model Kits | Operation V Studio'
        desc = 'Shop Bandai 30 Minutes Sisters (30MS) character model kits, body parts, hair parts and accessories. Shipping across Canada; Montreal pickup.'
        h1 = '30 Minutes Sisters'
    }
    'pokemon' = @{
        title = "Pok`u00e9mon Model Kits & Bandai Plastic Kits | Operation V Studio"
        desc = "Shop Bandai Pok`u00e9mon model kits and plastic kits, including Pok`u00e9mon Quick!! and fan-favourite characters. Shipping across Canada; Montreal pickup."
        h1 = "Pok`u00e9mon"
    }
    'evangelion' = @{
        title = 'Evangelion Model Kits & EVA Plastic Models | Operation V Studio'
        desc = 'Shop Evangelion model kits and EVA plastic models, including MODEROID releases. Shipping across Canada with pickup in Montreal.'
        h1 = 'Evangelion'
    }
}

function Test-CollectionPage {
    param(
        [string]$Url,
        [hashtable]$Exp,
        [string]$Handle
    )

    $r = Invoke-WebRequest -Uri $Url -UseBasicParsing -MaximumRedirection 5
    $html = $r.Content
    $status = $r.StatusCode

    $titleMatches = [regex]::Matches($html, '(?is)<title(?![^>]*\bid=)[^>]*>(.*?)</title>')
    $svgTitleCount = ([regex]::Matches($html, '(?is)<title[^>]*\bid=')).Count
    $metaDescMatches = [regex]::Matches($html, '(?is)<meta\s+name="description"\s+content="([^"]*)"')
    $canonicalMatches = [regex]::Matches($html, '(?is)<link\s+rel="canonical"\s+href="([^"]*)"')
    $noindex = $html -match 'noindex'
    $h1Matches = [regex]::Matches($html, '(?is)<h1[^>]*>(.*?)</h1>')
    $grid = $html -match 'product-grid|collection-product|card-wrapper'

    $norm = {
        param([string]$s)
        $s = [System.Net.WebUtility]::HtmlDecode($s)
        $s = $s -replace '\u2014', '-'
        ($s -replace '\s+', ' ').Trim()
    }

    $titleText = if ($titleMatches.Count -ge 1) { & $norm $titleMatches[0].Groups[1].Value } else { '' }
    $descText = if ($metaDescMatches.Count -ge 1) { & $norm $metaDescMatches[0].Groups[1].Value } else { '' }
    $expTitle = & $norm $Exp.title
    $expDesc = & $norm $Exp.desc
    $canonical = if ($canonicalMatches.Count -ge 1) { $canonicalMatches[0].Groups[1].Value.Trim() } else { '' }

    $h1Texts = @()
    foreach ($m in $h1Matches) {
        $t = ($m.Groups[1].Value -replace '(?is)<[^>]+>', '' -replace '\s+', ' ').Trim()
        if ($t -ne '') { $h1Texts += $t }
    }

    $titleOk = ($titleMatches.Count -ge 1) -and ($titleText -eq $expTitle)
    $singleDocTitle = ($titleMatches.Count -eq 1)
    $descOk = ($metaDescMatches.Count -eq 1) -and ($descText -eq $expDesc)
    $canonicalExpected = "https://operationvstudio.com/collections/$Handle"
    $canonicalOk = ($canonicalMatches.Count -eq 1) -and ($canonical -eq $canonicalExpected)
    $indexable = -not $noindex
    $h1Count = $h1Texts.Count
    $h1Ok = ($h1Count -eq 1) -and ($h1Texts[0] -eq $Exp.h1)
    $gridOk = $grid

    $pass = ($status -eq 200) -and $titleOk -and $descOk -and $canonicalOk -and $indexable -and $h1Ok -and $gridOk

    [pscustomobject]@{
        Handle = $Handle
        SeoTitleMatch = if ($titleOk) { 'YES' } else { "NO ($titleText)" }
        DocTitleTags = $titleMatches.Count
        SvgPaymentTitles = $svgTitleCount
        MetaDescriptionMatch = if ($descOk) { 'YES' } else { 'NO' }
        HTTP = $status
        Canonical = if ($canonicalOk) { 'SELF' } else { $canonical }
        Indexable = if ($indexable) { 'YES' } else { 'NO' }
        H1Count = $h1Count
        H1Changed = if ($h1Ok) { 'NO' } else { "YES ($($h1Texts -join ' | '))" }
        ProductGrid = if ($gridOk) { 'PASS' } else { 'FAIL' }
        PassFail = if ($pass) { 'PASS' } else { 'FAIL' }
    }
}

$rows = @()
foreach ($handle in $expected.Keys | Sort-Object) {
    $url = "https://operationvstudio.com/collections/$handle"
    $rows += Test-CollectionPage -Url $url -Exp $expected[$handle] -Handle $handle
    Start-Sleep -Milliseconds 800
}

$filtered = Test-CollectionPage -Url 'https://operationvstudio.com/collections/high-grade-hg?ovs_mk_series=gundam_wing' -Exp $expected['high-grade-hg'] -Handle 'high-grade-hg'

$rows | Format-Table -AutoSize
Write-Host "`nFiltered HG canonical test:"
$filtered | Format-List

if (($rows | Where-Object { $_.PassFail -ne 'PASS' }).Count -gt 0 -or $filtered.PassFail -ne 'PASS') { exit 1 }
