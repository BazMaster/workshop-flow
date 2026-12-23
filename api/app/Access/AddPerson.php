<?php

declare(strict_types=1);

namespace App\Access;

use App\Workshop\Workshop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AddPerson extends Command
{
    protected $signature = 'person:add {name} {email} {role : manager, designer or worker}';

    protected $description = 'Add somebody who can sign in. The password is asked for, so it does not stay in the shell history.';

    public function handle(Workshop $workshop): int
    {
        if ($workshop->isDemo()) {
            $this->error('DEMO_MODE is on: anybody can enter as a manager. Turn it off before you add real people.');

            return self::FAILURE;
        }

        $input = [
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'role' => $this->argument('role'),
            'password' => $this->secret('Password (10 characters or more)'),
        ];

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:people'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', 'string', 'min:10', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $person = Person::query()->create($input);
        $this->info("{$person->name} can sign in now.");

        return self::SUCCESS;
    }
}
