<?php

declare(strict_types=1);

namespace Mailvetted\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * The full API client: Mailvetted::verify($email), ::verifyMany($list), ::find([...]), ::account() ...
 *
 * @see \Mailvetted\Mailvetted
 */
final class Mailvetted extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Mailvetted\Mailvetted::class;
    }
}
