<?php

declare(strict_types=1);

namespace App\Enums;

enum AdType: string
{
    /** Network markup, rendered as raw HTML. */
    case AdSense = 'adsense';

    /** An image we host, linking wherever the sponsor asked. */
    case DirectBanner = 'direct_banner';

    public function label(): string
    {
        return match ($this) {
            self::AdSense => __('Ad network code'),
            self::DirectBanner => __('Direct sponsor banner'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
