<?php

/**
 * app/Models/DuplicateUserException.php
 *
 * Thrown when a user INSERT violates a unique key (username or email).
 *
 * The registration flow checks availability with a SELECT before inserting, but
 * that check is not atomic — two concurrent submissions (or a double-clicked
 * form) can both pass it. Converting the resulting SQLSTATE 23000 into this
 * exception lets the controller show a normal validation message instead of a
 * 500 error page.
 */

declare(strict_types=1);

namespace App\Models;

class DuplicateUserException extends \RuntimeException
{
    /** @var string 'username', 'email', or 'unknown' */
    private string $field;

    public function __construct(string $field = 'unknown', string $message = '', ?\Throwable $previous = null)
    {
        $this->field = $field;

        if ($message === '') {
            $message = match ($field) {
                'username' => 'That username is already taken.',
                'email'    => 'An account with that email address already exists.',
                default    => 'Those account details are already in use.',
            };
        }

        parent::__construct($message, 0, $previous);
    }

    public function field(): string
    {
        return $this->field;
    }

    /**
     * Convert a PDOException into a DuplicateUserException when it represents a
     * unique-key violation. Any other database error is re-thrown untouched so
     * genuine faults are not disguised as validation problems.
     */
    public static function fromPdoException(\PDOException $e): \Throwable
    {
        $isDuplicate = ($e->getCode() === '23000')
            || (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062);

        if (!$isDuplicate) {
            return $e;
        }

        $message = $e->getMessage();
        $field   = 'unknown';

        if (str_contains($message, 'uq_users_username') || str_contains($message, "for key 'username'")) {
            $field = 'username';
        } elseif (str_contains($message, 'uq_users_email') || str_contains($message, "for key 'email'")) {
            $field = 'email';
        }

        return new self($field, '', $e);
    }
}
