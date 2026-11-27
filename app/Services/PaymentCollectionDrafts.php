<?php

namespace App\Services;

use App\Models\PaymentCollectionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

/** Private working amounts, independent of submitted and approved collection targets. */
class PaymentCollectionDrafts
{
    public const TABLE = 'payment_collection_plan_drafts';

    public function connection(): ConnectionInterface
    {
        return (new PaymentCollectionPlan)->getConnection();
    }

    public function available(): bool
    {
        return $this->connection()->getSchemaBuilder()->hasTable(self::TABLE);
    }

    public function owned(User $user): Builder
    {
        $connection = $this->connection();

        return $connection->table(self::TABLE)->where('user_id', $user->id)
            ->whereIn('customer_id', $connection->table('customers')->select('id')
                ->where('user_id', $user->id)->where('type', 'web')->where('is_active', 1));
    }

    public function save(User $user, array $input): object
    {
        $month = $input['collection_month'].'-01';
        if ($month <= CarbonImmutable::now()->startOfMonth()->toDateString()) {
            throw ValidationException::withMessages(['collection_month' => 'Collection targets can only be added or edited for upcoming months.']);
        }

        $connection = $this->connection();

        return $connection->transaction(function () use ($connection, $user, $input, $month) {
            // Serialize draft edits with the existing final submission's customer lock.
            $customer = $connection->table('customers')->where('id', $input['customer_id'])
                ->where('user_id', $user->id)->where('type', 'web')->where('is_active', 1)
                ->lockForUpdate()->first(['id']);
            abort_unless($customer, 404);

            $plan = $connection->table('payment_collection_plans')->where('customer_id', $input['customer_id'])
                ->where('collection_month', $month)->first();
            if ($plan && ($plan->approved_at !== null || $plan->planned_amount > 0)) {
                throw ValidationException::withMessages(['planned_amount' => 'This collection target is already approved and cannot be edited.']);
            }
            if ($plan && $plan->next_reviewer_id !== null && (int) $plan->submitted_by === (int) $user->id) {
                throw ValidationException::withMessages(['planned_amount' => 'This target has moved to the next approver and cannot be edited.']);
            }

            $connection->table(self::TABLE)->upsert([
                'user_id' => $user->id,
                'customer_id' => $input['customer_id'],
                'collection_month' => $month,
                'planned_amount' => $input['planned_amount'],
                'created_at' => now(),
                'updated_at' => now(),
            ], ['user_id', 'customer_id', 'collection_month'], ['planned_amount', 'updated_at']);

            return $connection->table(self::TABLE)->where('user_id', $user->id)
                ->where('customer_id', $input['customer_id'])->where('collection_month', $month)->first();
        });
    }

    public function discardSubmitted(User $user, array $input): void
    {
        // A concurrent newer draft with a different amount must survive final submission.
        $this->connection()->table(self::TABLE)->where('user_id', $user->id)
            ->where('customer_id', $input['customer_id'])->where('collection_month', $input['collection_month'].'-01')
            ->where('planned_amount', $input['planned_amount'])->delete();
    }
}
