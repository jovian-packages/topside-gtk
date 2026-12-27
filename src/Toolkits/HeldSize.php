<?php

namespace Jovian\UIToolkits\GTK\Toolkits;

use GtkWidget;
use GdkRectangle;
use GtkOrientation;
use GtkSizeRequestMode;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Align;
use Surface\Contracts\Toolkits\UI\Style;

/**
 * How large a held widget is, and where it lies in its holder, by its style.
 *
 * With a shape, its height follows its width, between the style's least and most heights; when it
 * fills downward alone, its width follows its height. A most size holds it on its axis, and it lies
 * in what room is over where its align says. It is never smaller than what lies in it needs, as GTK
 * gives no widget less than its least size.
 *
 * Lengths here are the widget's with its margin, as GTK measures and places them.
 */
final class HeldSize
{
    public function __construct(public Style $style) {}

    /**
     * Whether a style asks for what GTK has no style of its own for. A most size equal to the least
     * is a set size, which a size request holds.
     */
    public static function needed(Style $style): bool
    {
        return self::ratio($style) > 0.0 || self::capsWidth($style) || self::capsHeight($style);
    }

    public static function capsWidth(Style $style): bool
    {
        return ($style->maxSize?->width ?? 0) > ($style->minSize?->width ?? 0);
    }

    public static function capsHeight(Style $style): bool
    {
        return ($style->maxSize?->height ?? 0) > ($style->minSize?->height ?? 0);
    }

    /**
     * Whether the width follows the height, as it does for a shape that fills downward alone.
     */
    public static function followsHeight(Style $style): bool
    {
        return self::ratio($style) > 0.0 && $style->fill === Fill::VERTICAL;
    }

    public function mode(): GtkSizeRequestMode
    {
        return self::followsHeight($this->style) ? GtkSizeRequestMode::WIDTH_FOR_HEIGHT : GtkSizeRequestMode::HEIGHT_FOR_WIDTH;
    }

    /**
     * @return array{int, int} the least and the natural length
     */
    public function measure(GtkWidget $held, GtkOrientation $orientation, int $forSize): array
    {
        if ($orientation === GtkOrientation::HORIZONTAL) {
            $across = $held->measure(GtkOrientation::HORIZONTAL, -1);
            if (self::followsHeight($this->style)) {
                $height = $forSize < 0 ? $held->measure(GtkOrientation::VERTICAL, -1)['natural'] : $forSize;
                $width = max($across['minimum'], $this->widthAt($this->cappedHeight($height)));

                return [$width, $width];
            }

            return [$across['minimum'], max($across['minimum'], $this->cappedWidth($across['natural']))];
        }

        $width = $this->width($held, $forSize);
        $down = $held->measure(GtkOrientation::VERTICAL, $width);
        if (self::ratio($this->style) > 0.0 && !self::followsHeight($this->style)) {
            $height = max($down['minimum'], $this->heightAt($width));

            return [$height, $height];
        }

        return [$down['minimum'], max($down['minimum'], $this->cappedHeight($down['natural']))];
    }

    /**
     * Where the widget lies in a holder of $width by $height.
     */
    public function placed(GtkWidget $held, int $width, int $height): GdkRectangle
    {
        $across = $this->width($held, $width);
        if (self::followsHeight($this->style)) {
            $least = $held->measure(GtkOrientation::HORIZONTAL, -1)['minimum'];
            $across = max($least, min($width, $this->widthAt($this->cappedHeight($height))));
        }

        $down = $this->cappedHeight($height);
        if (self::ratio($this->style) > 0.0 && !self::followsHeight($this->style)) {
            $down = min($height, $this->heightAt($across));
        }
        $down = max($down, $held->measure(GtkOrientation::VERTICAL, $across)['minimum']);

        return new GdkRectangle(
            self::before($this->style->align?->horizontal, $width - $across),
            self::before($this->style->align?->vertical, $height - $down),
            $across,
            $down,
        );
    }

    /**
     * How wide the widget is with $width to lie in, or with none told, its natural width.
     */
    private function width(GtkWidget $held, int $width): int
    {
        $across = $held->measure(GtkOrientation::HORIZONTAL, -1);

        return max($across['minimum'], $this->cappedWidth($width < 0 ? $across['natural'] : $width));
    }

    private function heightAt(int $width): int
    {
        $margin = $this->style->margin;
        $height = (int) round(($width - ($margin?->left ?? 0) - ($margin?->right ?? 0)) / self::ratio($this->style));

        return $this->cappedHeight(max($height, $this->style->minSize?->height ?? 0) + ($margin?->top ?? 0) + ($margin?->bottom ?? 0));
    }

    private function widthAt(int $height): int
    {
        $margin = $this->style->margin;
        $width = (int) round(($height - ($margin?->top ?? 0) - ($margin?->bottom ?? 0)) * self::ratio($this->style));

        return $this->cappedWidth(max($width, $this->style->minSize?->width ?? 0) + ($margin?->left ?? 0) + ($margin?->right ?? 0));
    }

    private function cappedWidth(int $width): int
    {
        $most = $this->style->maxSize?->width ?? 0;
        $margin = $this->style->margin;

        return $most > 0 ? min($width, $most + ($margin?->left ?? 0) + ($margin?->right ?? 0)) : $width;
    }

    private function cappedHeight(int $height): int
    {
        $most = $this->style->maxSize?->height ?? 0;
        $margin = $this->style->margin;

        return $most > 0 ? min($height, $most + ($margin?->top ?? 0) + ($margin?->bottom ?? 0)) : $height;
    }

    private static function ratio(Style $style): float
    {
        return max(0.0, $style->aspectRatio ?? 0.0);
    }

    /**
     * How much of the room that is over lies before the widget.
     */
    private static function before(?Align $align, int $over): int
    {
        return match ($align) {
            Align::CENTER => intdiv(max(0, $over), 2),
            Align::END => max(0, $over),
            default => 0,
        };
    }
}
