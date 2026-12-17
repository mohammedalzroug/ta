<?php

namespace App\Support;

/**
 * مُولِّد باركود Code 128 بصيغة SVG (بدون مكتبات خارجية).
 * يستخدم المجموعة C للأرقام الزوجية الطويلة (أقصر عرضاً)، والمجموعة B لغيرها.
 */
class Barcode128
{
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_B = 104;

    private const START_C = 105;

    private const STOP = 106;

    /** رموز الترميز (قيم 0..106) مع رمز التحقق والإيقاف */
    public static function codes(string $text): array
    {
        $text = preg_replace('/[^\x20-\x7E]/', '', $text);
        if (preg_match('/^\d+$/', $text) && strlen($text) >= 4 && strlen($text) % 2 === 0) {
            $codes = [self::START_C];
            foreach (str_split($text, 2) as $pair) {
                $codes[] = (int) $pair;
            }
        } else {
            $codes = [self::START_B];
            foreach (str_split($text) as $ch) {
                $codes[] = ord($ch) - 32;
            }
        }
        $sum = $codes[0];
        for ($i = 1; $i < count($codes); $i++) {
            $sum += $codes[$i] * $i;
        }
        $codes[] = $sum % 103;
        $codes[] = self::STOP;

        return $codes;
    }

    /** نمط الأشرطة: سلسلة عروض بالتناوب شريط/فراغ تبدأ بشريط */
    public static function widths(string $text): string
    {
        return implode('', array_map(fn ($c) => self::PATTERNS[$c], self::codes($text)));
    }

    /** SVG بعرض متناسب: الوحدة = 1، مع هامش هادئ 10 وحدات من الجانبين */
    public static function svg(string $text, float $height = 40, string $class = ''): string
    {
        $x = 10;
        $rects = '';
        foreach (str_split(self::widths($text)) as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="'.$height.'"/>';
            }
            $x += (int) $w;
        }
        $total = $x + 10;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$total.' '.$height.'" preserveAspectRatio="none" class="'.e($class).'" role="img" aria-label="'.e($text).'">'.$rects.'</svg>';
    }
}
