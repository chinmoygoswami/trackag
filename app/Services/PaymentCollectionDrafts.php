<?php

namespace App\Services;

use App\Models\PaymentCollectionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Private working amounts, independent of submitted and approved collection targets. */
class PaymentCollectionDrafts
{
    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= storage_path('app/private/payment-collection-drafts');
    }

    public function connection(): ConnectionInterface
    {
        return (new PaymentCollectionPlan)->getConnection();
    }

    public function available(): bool
    {
        return (is_dir($this->directory) || @mkdir($this->directory, 0750, true)) && is_writable($this->directory);
    }

    public function owned(User $user): Collection
    {
        $drafts = collect($this->withFile($user, fn (array &$records) => $records, false))
            ->map(fn ($record) => (object) $record);
        if ($drafts->isEmpty()) {
            return collect();
        }
        $ids = $this->connection()->table('customers')->where('user_id', $user->id)
            ->where('type', 'web')->where('is_active', 1)->whereIn('id', $drafts->pluck('customer_id'))->pluck('id');

        return $drafts->whereIn('customer_id', $ids);
    }

    private function withFile(User $user, callable $callback, bool $write = true, ?ConnectionInterface $connection = null): mixed
    {
        if (! $this->available()) {
            throw new RuntimeException('Collection draft file storage is unavailable.');
        }
        $connection ??= $this->connection();
        $key = hash('sha256', json_encode([$connection->getName(), $connection->getDatabaseName(), (int) $user->id], JSON_THROW_ON_ERROR));
        $path = $this->directory.'/'.$key.'.json';
        $lock = fopen($path.'.lock', 'c');
        if (! $lock) {
            throw new RuntimeException('Cannot open collection draft storage lock.');
        }
        $temporary = null;
        try {
            if (! flock($lock, $write ? LOCK_EX : LOCK_SH)) {
                throw new RuntimeException('Cannot lock collection draft storage.');
            }
            $records = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
            $result = $callback($records);
            if ($write) {
                $temporary = $path.'.'.Str::uuid().'.tmp';
                $contents = json_encode($records, JSON_THROW_ON_ERROR);
                if (file_put_contents($temporary, $contents) === false || ! chmod($temporary, 0600) || ! rename($temporary, $path)) {
                    throw new RuntimeException('Cannot save collection draft file.');
                }
            }

            return $result;
        } finally {
            if ($temporary && is_file($temporary)) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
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

            return $this->withFile($user, function (array &$records) use ($input, $month) {
                $key = $input['customer_id'].'/'.$month;
                $parts = explode('.', (string) $input['planned_amount']);
                $amount = (ltrim($parts[0], '0') ?: '0').'.'.str_pad($parts[1] ?? '', 2, '0');
                $records[$key] = [
                    'id' => $records[$key]['id'] ?? (string) Str::uuid(),
                    'customer_id' => (int) $input['customer_id'],
                    'collection_month' => $month,
                    'planned_amount' => $amount,
                    'updated_at' => now()->toDateTimeString(),
                ];

                return (object) $records[$key];
            }, true, $connection);
        });
    }

    public function discardSubmitted(User $user, array $input): void
    {
        // A concurrent newer draft with a different amount must survive final submission.
        $this->withFile($user, function (array &$records) use ($input) {
            $key = $input['customer_id'].'/'.$input['collection_month'].'-01';
            $parts = explode('.', (string) $input['planned_amount']);
            $amount = (ltrim($parts[0], '0') ?: '0').'.'.str_pad($parts[1] ?? '', 2, '0');
            if (($records[$key]['planned_amount'] ?? null) === $amount) {
                unset($records[$key]);
            }
        });
    }
}
