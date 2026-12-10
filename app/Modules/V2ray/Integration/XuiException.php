<?php

namespace App\Modules\V2ray\Integration;

use RuntimeException;

class XuiException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }
}
