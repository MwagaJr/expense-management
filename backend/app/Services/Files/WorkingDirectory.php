<?php

namespace App\Services\Files;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** A private scratch directory for decrypted files that is always removed afterwards. */
class WorkingDirectory
{
    /**
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return T
     */
    public static function use(callable $callback): mixed
    {
        $path = sys_get_temp_dir().'/expenses-'.Str::random(20);
        mkdir($path, 0700);
        try {
            return $callback($path);
        } finally {
            File::deleteDirectory($path);
        }
    }
}
