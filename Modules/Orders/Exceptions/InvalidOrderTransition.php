<?php

namespace Modules\Orders\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class InvalidOrderTransition extends HttpException
{
    public function __construct()
    {
        parent::__construct(422, 'This order status transition is not allowed.');
    }
}
