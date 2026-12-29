<?php

declare(strict_types=1);

namespace App\Support;

use GdImage;

/** PNG charts for printable dashboard reports. */
final class ReportChart
{
    /**
     * @param  array<string, array{billed: int, collected: int, profit: int, label?: string}>  $months
     */
    public static function monthly(array $months): ?string
    {
        $labels = [];
        $billed = [];
        $collected = [];
        $profit = [];

        foreach ($months as $month) {
            $labels[] = (string) ($month['label'] ?? '');
            $billed[] = ((int) $month['billed']) / 100;
            $collected[] = ((int) $month['collected']) / 100;
            $profit[] = ((int) $month['profit']) / 100;
        }

        return self::grouped(
            __('ui.dashboard.monthly'),
            $labels,
            [
                ['label' => __('ui.dashboard.billed'), 'color' => [31, 75, 153], 'values' => $billed],
                ['label' => __('ui.dashboard.collected'), 'color' => [5, 150, 105], 'values' => $collected],
                ['label' => __('ui.profit'), 'color' => [245, 158, 11], 'values' => $profit],
            ],
        );
    }

    /** @param  list<array<string, mixed>>  $sheets */
    public static function sheets(array $sheets): ?string
    {
        $labels = [];
        $billed = [];
        $collected = [];
        $pending = [];

        foreach ($sheets as $sheet) {
            $labels[] = (string) $sheet['label'];
            $billed[] = ((int) $sheet['billed']) / 100;
            $collected[] = ((int) $sheet['collected']) / 100;
            $pending[] = ((int) $sheet['pending']) / 100;
        }

        return self::grouped(
            __('ui.dashboard.by_sheet'),
            $labels,
            [
                ['label' => __('ui.dashboard.billed'), 'color' => [31, 75, 153], 'values' => $billed],
                ['label' => __('ui.dashboard.collected'), 'color' => [5, 150, 105], 'values' => $collected],
                ['label' => __('ui.dashboard.pending'), 'color' => [217, 119, 6], 'values' => $pending],
            ],
            760,
            280,
        );
    }

    /**
     * @param  array<string, array{count: int, amount: int}>  $aging
     */
    public static function aging(array $aging): ?string
    {
        return self::horizontal(
            __('ui.dashboard.aging'),
            [
                ['label' => __('ui.dashboard.aging_current'), 'color' => [31, 75, 153], 'value' => ((int) $aging['current']['amount']) / 100],
                ['label' => __('ui.dashboard.aging_15'), 'color' => [245, 158, 11], 'value' => ((int) $aging['late15']['amount']) / 100],
                ['label' => __('ui.dashboard.aging_25'), 'color' => [220, 38, 38], 'value' => ((int) $aging['late25']['amount']) / 100],
            ],
        );
    }

    /** @param  array<string, mixed>  $data */
    public static function collection(array $data): ?string
    {
        return self::horizontal(
            __('ui.dashboard.report_chart_collection'),
            [
                ['label' => __('ui.dashboard.collected'), 'color' => [5, 150, 105], 'value' => ((int) $data['collected']) / 100],
                ['label' => __('ui.dashboard.pending'), 'color' => [217, 119, 6], 'value' => ((int) $data['pending']) / 100],
            ],
        );
    }

    /**
     * @param  list<string>  $labels
     * @param  list<array{label: string, color: array{0: int, 1: int, 2: int}, values: list<float>}>  $series
     */
    private static function grouped(string $title, array $labels, array $series, int $width = 920, int $height = 320): ?string
    {
        $image = self::canvas($width, $height);

        if ($image === null) {
            return null;
        }

        $ink = imagecolorallocate($image, 17, 24, 39);
        $muted = imagecolorallocate($image, 107, 114, 128);
        $grid = imagecolorallocate($image, 229, 231, 235);
        $axis = imagecolorallocate($image, 156, 163, 175);
        self::text($image, 16, 22, $title, true, 13, $ink);
        self::legend($image, $series, 16, 40);

        $left = 72;
        $right = $width - 18;
        $top = 62;
        $bottom = $height - 42;
        $plotW = max(1, $right - $left);
        $plotH = max(1, $bottom - $top);
        $values = [];

        foreach ($series as $item) {
            foreach ($item['values'] as $value) {
                $values[] = $value;
            }
        }

        $min = min(0, ...($values === [] ? [0] : $values));
        $max = max(1, ...($values === [] ? [1] : $values));
        $span = max(0.01, $max - $min);
        $zeroY = (int) round($bottom - (($min * -1) / $span) * $plotH);

        for ($tick = 0; $tick <= 4; $tick++) {
            $amount = $min + ($span * $tick / 4);
            $y = (int) round($bottom - (($amount - $min) / $span) * $plotH);
            imageline($image, $left, $y, $right, $y, $grid);
            self::text($image, 8, $y + 4, self::compact($amount), false, 9, $muted);
        }

        imageline($image, $left, $top, $left, $bottom, $axis);
        imageline($image, $left, $zeroY, $right, $zeroY, $axis);

        $groups = max(1, count($labels));
        $groupW = $plotW / $groups;
        $barCount = max(1, count($series));
        $barW = max(4, (int) floor(($groupW - 10) / $barCount) - 2);

        foreach ($labels as $index => $label) {
            $origin = (int) round($left + ($groupW * $index) + 6);

            foreach ($series as $seriesIndex => $item) {
                $value = $item['values'][$index] ?? 0.0;
                $color = imagecolorallocate($image, $item['color'][0], $item['color'][1], $item['color'][2]);
                $x1 = $origin + ($seriesIndex * ($barW + 2));
                $x2 = $x1 + $barW;
                $y = (int) round($bottom - (($value - $min) / $span) * $plotH);
                imagefilledrectangle($image, $x1, min($y, $zeroY), $x2, max($y, $zeroY), $color);
            }

            self::text($image, $origin, $bottom + 18, $label, false, 9, $muted);
        }

        return self::encode($image);
    }

    /** @param  list<array{label: string, color: array{0: int, 1: int, 2: int}, value: float}>  $rows */
    private static function horizontal(string $title, array $rows, int $width = 720, int $height = 220): ?string
    {
        $image = self::canvas($width, $height);

        if ($image === null) {
            return null;
        }

        $ink = imagecolorallocate($image, 17, 24, 39);
        $muted = imagecolorallocate($image, 107, 114, 128);
        $track = imagecolorallocate($image, 243, 244, 246);
        self::text($image, 16, 22, $title, true, 13, $ink);

        $max = 1.0;

        foreach ($rows as $row) {
            $max = max($max, $row['value']);
        }

        $top = 48;
        $labelW = 168;
        $barLeft = $labelW + 12;
        $barRight = $width - 92;
        $barMax = max(1, $barRight - $barLeft);
        $rowH = (int) floor(($height - $top - 16) / max(1, count($rows)));

        foreach ($rows as $index => $row) {
            $y = $top + ($index * $rowH);
            $color = imagecolorallocate($image, $row['color'][0], $row['color'][1], $row['color'][2]);
            $barW = $row['value'] <= 0 ? 0 : max(6, (int) round($row['value'] / $max * $barMax));
            self::text($image, 16, $y + 16, $row['label'], false, 11, $ink);
            imagefilledrectangle($image, $barLeft, $y + 8, $barRight, $y + 24, $track);
            imagefilledrectangle($image, $barLeft, $y + 8, $barLeft + $barW, $y + 24, $color);
            self::text($image, $barRight + 10, $y + 18, self::money($row['value']), false, 10, $muted);
        }

        return self::encode($image);
    }

    private static function canvas(int $width, int $height): ?GdImage
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            return null;
        }

        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, $width, $height, $white);
        imagealphablending($image, true);

        return $image;
    }

    /**
     * @param  list<array{label: string, color: array{0: int, 1: int, 2: int}}>  $series
     */
    private static function legend(GdImage $image, array $series, int $x, int $y): void
    {
        $muted = imagecolorallocate($image, 75, 85, 99);

        foreach ($series as $item) {
            $color = imagecolorallocate($image, $item['color'][0], $item['color'][1], $item['color'][2]);
            imagefilledrectangle($image, $x, $y - 8, $x + 10, $y + 2, $color);
            self::text($image, $x + 16, $y + 2, $item['label'], false, 10, $muted);
            $x += 16 + self::textWidth($item['label'], 10) + 18;
        }
    }

    private static function text(GdImage $image, int $x, int $y, string $text, bool $bold, int $size, int $color): void
    {
        $font = self::font($bold);

        if ($font !== null) {
            imagettftext($image, $size, 0, $x, $y, $color, $font, $text);

            return;
        }

        imagestring($image, 3, $x, $y - 10, $text, $color);
    }

    private static function textWidth(string $text, int $size): int
    {
        $font = self::font(false);

        if ($font === null) {
            return strlen($text) * 7;
        }

        $box = imagettfbbox($size, 0, $font, $text);

        return $box === false ? strlen($text) * 7 : (int) abs($box[2] - $box[0]);
    }

    private static function font(bool $bold): ?string
    {
        $path = base_path('vendor/dompdf/dompdf/lib/fonts/'.($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf'));

        return is_file($path) ? $path : null;
    }

    private static function compact(float $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        $abs = abs($amount);

        if ($abs >= 1000) {
            return $sign.'$'.number_format($abs / 1000, $abs >= 10000 ? 0 : 1).'k';
        }

        return $sign.'$'.number_format($abs, 0);
    }

    private static function money(float $amount): string
    {
        return ($amount < 0 ? '-' : '').'$'.number_format(abs($amount), 2);
    }

    private static function encode(GdImage $image): string
    {
        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($binary);
    }
}
