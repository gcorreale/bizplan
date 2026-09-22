<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Household;

final class Onboarding
{
    /** @var list<array{name:string,type:string,color:string}> */
    private const CATEGORIES = [
        ['name' => 'Stipendio', 'type' => 'income', 'color' => '#1F5C45'],
        ['name' => 'Extra', 'type' => 'income', 'color' => '#3D8B6E'],
        ['name' => 'Casa', 'type' => 'expense', 'color' => '#D4784A'],
        ['name' => 'Spesa', 'type' => 'expense', 'color' => '#C45C26'],
        ['name' => 'Trasporti', 'type' => 'expense', 'color' => '#4A6FA5'],
        ['name' => 'Salute', 'type' => 'expense', 'color' => '#B85C73'],
        ['name' => 'Scuola', 'type' => 'expense', 'color' => '#6B5B95'],
        ['name' => 'Svago', 'type' => 'expense', 'color' => '#E0A458'],
        ['name' => 'Bollette', 'type' => 'expense', 'color' => '#5C6B63'],
        ['name' => 'Altro', 'type' => 'expense', 'color' => '#8A8178'],
    ];

    public static function seedUser(int $userId): void
    {
        foreach (self::CATEGORIES as $cat) {
            Category::create([
                'user_id' => $userId,
                'name' => $cat['name'],
                'type' => $cat['type'],
                'color' => $cat['color'],
            ]);
        }
        Household::ensure($userId, 'Famiglia');
    }
}
