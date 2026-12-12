<?php

namespace App\Enums;

enum Role: string
{
    case Member = 'member';
    case Librarian = 'librarian';
    case Admin = 'admin';

    public function isStaff(): bool
    {
        return $this !== self::Member;
    }

    public function label(): string
    {
        return match ($this) {
            self::Member => 'Member',
            self::Librarian => 'Librarian',
            self::Admin => 'Administrator',
        };
    }
}
