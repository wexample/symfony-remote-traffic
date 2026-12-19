<?php

namespace Wexample\SymfonyRemoteTraffic\Entity\Traits\Manipulator;

use Wexample\SymfonyHelpers\Entity\Traits\Manipulator\EntityManipulatorTrait;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;

trait TrafficCallEntityManipulatorTrait
{
    use EntityManipulatorTrait;

    public static function getEntityClassName(): string
    {
        return TrafficCall::class;
    }
}
