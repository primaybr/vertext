<?php

declare(strict_types=1);

namespace App\Modules\ErpHr;

use App\Models\SettingModel;
use Core\Database\Connection;
use Core\Model;

/** Which days somebody is supposed to work. */
final class WorkDays
{
    /** Digits of the usual working days: 1 is Monday, 7 is Sunday */
    public const SETTING = 'erp_hr_work_days';
    public const NAMES   = ['1' => 'Mon', '2' => 'Tue', '3' => 'Wed', '4' => 'Thu', '5' => 'Fri', '6' => 'Sat', '7' => 'Sun'];

    public static function usual(): string
    {
        return (string) (new SettingModel())->getValue(self::SETTING, '12345') ?: '12345';
    }

    /**
     * Turn the ticked days of a form into digits.
     *
     * @throws \DomainException The message is meant for the user
     */
    public static function parse(mixed $days): string
    {
        $days = array_filter((array) $days, static fn(mixed $day): bool => is_string($day) && isset(self::NAMES[$day]));
        sort($days);

        return implode('', array_unique($days));
    }

    /** "Mon, Tue, Wed" */
    public static function describe(string $days): string
    {
        return implode(', ', array_map(static fn(string $day): string => self::NAMES[$day], str_split($days)));
    }

    /** @return array<string, string> Name by date */
    public static function holidays(Connection $db, string $from, string $to): array
    {
        return array_column(Model::on($db, 'erp_holidays')->select('holiday_on, name')->where('holiday_on', $from, '>=')->where('holiday_on', $to, '<=')->orderBy('holiday_on', 'ASC')->get() ?: [], 'name', 'holiday_on');
    }

    /**
     * The dates in a range on which somebody works.
     *
     * @param  string $own      The employee's own working days, or '' for the usual ones
     * @param  array  $holidays As holidays() returns them
     * @return list<string>
     */
    public static function between(string $from, string $to, string $own, array $holidays): array
    {
        $days  = $own === '' ? self::usual() : $own;
        $dates = [];
        for ($day = new \DateTimeImmutable($from), $last = new \DateTimeImmutable($to); $day <= $last; $day = $day->modify('+1 day')) {
            if (str_contains($days, $day->format('N')) && !isset($holidays[$day->format('Y-m-d')])) {
                $dates[] = $day->format('Y-m-d');
            }
        }

        return $dates;
    }
}
