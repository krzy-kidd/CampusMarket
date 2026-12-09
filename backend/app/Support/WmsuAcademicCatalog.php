<?php

namespace App\Support;

use RuntimeException;

final class WmsuAcademicCatalog
{
    private const LEVELS = ['undergraduate', 'graduate', 'post_baccalaureate'];

    private static ?array $catalog = null;

    public static function all(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }

        $path = resource_path('catalog/wmsu-academic-catalog.json');
        $json = file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException('The WMSU academic catalog could not be loaded.');
        }

        self::$catalog = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return self::$catalog;
    }

    public static function levels(): array
    {
        return self::LEVELS;
    }

    public static function collegesForLevel(string $level): array
    {
        $colleges = [];

        foreach (self::all()['colleges'] as $college) {
            foreach ($college['programs'] as $program) {
                if ($program['status'] === 'active' && $program['degree_level'] === $level) {
                    $colleges[] = $college['college_name'];
                    break;
                }
            }
        }

        return $colleges;
    }

    /** @return list<array{value: string, program_name: string, major: ?string, duration_track: string}> */
    public static function courseOptions(string $level, string $collegeName): array
    {
        $college = collect(self::all()['colleges'])
            ->firstWhere('college_name', $collegeName);

        if ($college === null) {
            return [];
        }

        $options = [];
        foreach ($college['programs'] as $program) {
            if ($program['status'] !== 'active' || $program['degree_level'] !== $level) {
                continue;
            }

            $majors = $program['majors'] === [] ? [null] : $program['majors'];
            foreach ($majors as $major) {
                $options[] = [
                    'value' => $major === null
                        ? $program['program_name']
                        : $program['program_name'].' — '.$major,
                    'program_name' => $program['program_name'],
                    'major' => $major,
                    'duration_track' => $program['duration_track'],
                ];
            }
        }

        return $options;
    }

    public static function durationTrackForCourse(string $level, string $collegeName, string $course): ?string
    {
        foreach (self::courseOptions($level, $collegeName) as $option) {
            if ($option['value'] === $course) {
                return $option['duration_track'];
            }
        }

        return null;
    }

    public static function levelForCourse(?string $collegeName, ?string $course): ?string
    {
        if ($collegeName === null || $course === null) {
            return null;
        }

        foreach (self::LEVELS as $level) {
            foreach (self::courseOptions($level, $collegeName) as $option) {
                if ($option['value'] === $course) {
                    return $level;
                }
            }
        }

        return null;
    }

    public static function undergraduateYearLevels(?string $track): array
    {
        $yearCount = match ($track) {
            '2-Year Track' => 2,
            '4-Year Track' => 4,
            '5-Year Track' => 5,
            default => 0,
        };

        if ($yearCount === 0) {
            return [];
        }

        return array_map(
            fn (int $year): string => ['First', 'Second', 'Third', 'Fourth', 'Fifth'][$year - 1].' year',
            range(1, $yearCount),
        );
    }
}
