<?php

namespace Modules\Orders\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class OrderCancellationNotAllowed extends HttpException
{
    public function __construct()
    {
        parent::__construct(409, 'This order can no longer be cancelled by this actor.');
    }
}
