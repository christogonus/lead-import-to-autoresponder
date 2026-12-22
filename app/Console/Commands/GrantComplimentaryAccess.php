<?php

namespace App\Console\Commands;

use App\Models\User;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Gives someone Lead2Crm without a Paddle subscription, or takes it away. The
 * user's own teams open for them and everyone they invite, exactly as a paid
 * subscription would. Run on the server; there is no admin screen.
 */
class GrantComplimentaryAccess extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'billing:complimentary
        {email : The email address of the user}
        {--until= : The last day of access (e.g. 2027-06-30); leave out for no end date}
        {--revoke : End the user\'s complimentary access now}';

    /**
     * The console command description.
     */
    protected $description = 'Give a user free access to Lead2Crm, or revoke it';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error("No user has the email address {$email}.");

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $user->revokeComplimentaryAccess();
            $this->info("Complimentary access for {$user->email} has been revoked.");

            return self::SUCCESS;
        }

        $until = null;

        if ($this->option('until') !== null) {
            try {
                $until = Carbon::parse((string) $this->option('until'))->endOfDay();
            } catch (InvalidFormatException) {
                $this->error('The --until date could not be read. Use a date such as 2027-06-30.');

                return self::FAILURE;
            }

            if ($until->isPast()) {
                $this->error('The --until date is in the past.');

                return self::FAILURE;
            }
        }

        $user->grantComplimentaryAccess($until);

        $this->info($until
            ? "{$user->email} has complimentary access until {$until->format('j F Y')}."
            : "{$user->email} has complimentary access with no end date.");

        return self::SUCCESS;
    }
}
