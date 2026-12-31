<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Thrown when an account cannot be deleted because something still depends on
 * it and the dependency cannot be resolved automatically.
 *
 * The message is written for an administrator to read on screen, so it can be
 * shown directly rather than surfacing a raw SQLSTATE 23000 / error 1451 as a
 * 500 page.
 */
final class UserDeletionException extends \RuntimeException
{
    /**
     * Convert the raw foreign-key violation into something explanatory,
     * naming the table that blocked the delete where MySQL reports it.
     */
    public static function fromPdoException(\PDOException $e): \Throwable
    {
        $isForeignKey = ($e->errorInfo[1] ?? null) === 1451
            || str_contains($e->getMessage(), 'foreign key constraint fails');

        if (!$isForeignKey) {
            return $e;
        }

        $table = null;
        if (preg_match('/`[^`]+`\.`([^`]+)`, CONSTRAINT/', $e->getMessage(), $m)) {
            $table = $m[1];
        }

        return new self(
            $table !== null
                ? sprintf(
                    'This account cannot be deleted because records in "%s" still '
                    . 'refer to it. Reassign or remove them first.',
                    $table
                )
                : 'This account cannot be deleted because other records still refer to it.',
            0,
            $e
        );
    }
}
