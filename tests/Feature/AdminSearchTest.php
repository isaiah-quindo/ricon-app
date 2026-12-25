<?php

namespace Tests\Feature;

use App\Models\GrantApplication;
use App\Models\Order;
use App\Models\QuizLead;
use App\Models\Registration;
use App\Models\TrainingSignup;
use App\Models\VolunteerApplication;
use App\Models\VolunteerMembership;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Postgres is case-sensitive with LIKE and SQLite is not, so this reads the Postgres query instead of running it. */
class AdminSearchTest extends TestCase
{
    public static function models(): array
    {
        return array_map(fn ($model) => [$model], [
            GrantApplication::class, Order::class, QuizLead::class, Registration::class, TrainingSignup::class, VolunteerApplication::class, VolunteerMembership::class,
        ]);
    }

    #[DataProvider('models')]
    public function test_search_ignores_case_on_postgres(string $model): void
    {
        $sql = $model::on('pgsql')->search('ana')->toSql();

        $this->assertStringContainsString(' ilike ', $sql);
        $this->assertStringNotContainsString(' like ', $sql);
    }
}
