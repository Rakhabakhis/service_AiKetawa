<?php

namespace App\Console\Commands;

use App\Enums\TokenStatus;
use App\Models\Token;
use Illuminate\Console\Command;

class SyncExpiredTokensCommand extends Command
{
    protected $signature = 'tokens:sync-expired';

    protected $description = 'Mark active tokens past their expires_at timestamp as expired';

    public function handle(): int
    {
        $count = Token::query()
            ->whereIn('status', [TokenStatus::Active->value, TokenStatus::Exhausted->value])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => TokenStatus::Expired->value]);

        $this->info("Marked {$count} expired token(s).");

        return self::SUCCESS;
    }
}
