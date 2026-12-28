<?php

namespace Tests\Unit;

use App\Http\Controllers\ReportController;
use App\Models\User;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class EmployeeActivityDateRangeTest extends TestCase
{
    public function test_activity_is_grouped_per_calendar_day_including_days_without_trips(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 7, 'name' => 'Employee']);
        $user->setRelations([
            'reportingManager' => null, 'state' => null,
            'trips' => collect([
                (object) ['id' => 5, 'trip_date' => '2026-02-02', 'starting_km' => 10, 'end_km' => 35, 'start_time' => '08:00', 'end_time' => '10:00', 'place_to_visit' => 'B'],
                (object) ['id' => 4, 'trip_date' => '2026-01-31', 'starting_km' => 1, 'end_km' => 11, 'start_time' => '09:00', 'end_time' => '10:00', 'place_to_visit' => 'A'],
            ]),
            'customers' => collect([
                (object) ['id' => 8, 'created_at' => '2026-02-01 12:00:00'],
                (object) ['id' => 9, 'created_at' => '2026-02-01 14:00:00'],
                (object) ['id' => 10, 'created_at' => '2026-02-02 23:59:59'],
            ]),
            'partyVisits' => collect([(object) ['visited_date' => '2026-01-31']]),
            'orders' => collect([(object) ['created_at' => '2026-02-01', 'items' => collect([['grand_total' => 200]])]]),
            'partyPayments' => collect([(object) ['payment_date' => '2026-02-02', 'amount' => 150]]),
            'farmVisits' => collect([(object) ['created_at' => '2026-02-01']]),
        ]);

        $method = new ReflectionMethod(ReportController::class, 'dailyRows');
        $rows = $method->invoke(new ReportController, $user);
        self::assertSame(['31/01/2026', '01/02/2026', '02/02/2026'], array_column($rows, 'date'));
        self::assertSame([4, null, 5], array_column($rows, 'trip_id'));
        self::assertSame([10.0, 0, 25.0], array_column($rows, 'travel_km'));
        self::assertSame([0, 2, 1], array_column($rows, 'new_party_count'));
        self::assertSame([8, 9], $rows[1]['new_parties']->pluck('id')->all());
        self::assertSame([1, 0, 0], array_column($rows, 'visit_party_count'));
        self::assertSame([0, 200, 0], array_column($rows, 'order_amount'));
        self::assertSame([0, 0, 150], array_column($rows, 'payment_collection'));
        self::assertSame([0, 1, 0], array_column($rows, 'field_demo'));

        $user->setRelation('trips', collect());
        self::assertSame([0, 2, 1], array_column($method->invoke(new ReportController, $user), 'new_party_count'));
    }
}
