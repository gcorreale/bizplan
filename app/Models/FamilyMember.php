<?php

declare(strict_types=1);

namespace App\Models;

final class FamilyMember extends UserScopedModel
{
    protected static string $table = 'family_members';
    protected static array $fillable = ['user_id', 'name', 'relationship', 'birthdate', 'notes'];
}
