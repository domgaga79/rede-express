<?php
// Shared validation for the legacy importer and its regression tests.
function legacy_validate(array $c, float $original, float $areaOriginal): void {
    if ($original < 0 || $areaOriginal < 0) {
        throw new RuntimeException('Valores históricos negativos');
    }
    if ($original > 0 && $c['bruto'] <= 0) {
        throw new RuntimeException('Orçamento com preço zerado');
    }
    if (min(abs($c['bruto']-$original), abs($c['total']-$original)) > 10) {
        throw new RuntimeException('Divergência financeira superior a R$ 10; revisar preços, medidas e desconto');
    }
    if (abs($c['area']-$areaOriginal) > max(0.1, $areaOriginal*0.01)) {
        throw new RuntimeException('Divergência de área; revisar unidades e medidas');
    }
}
function legacy_price(float $individual, float $general): float {
    return $individual > 0 ? $individual : $general;
}
