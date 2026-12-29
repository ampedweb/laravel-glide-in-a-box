<?php

namespace AmpedWeb\GlideInABox\Interfaces;

use League\Glide\Server;
use AmpedWeb\GlideInABox\Support\ServerDefinition;

interface ServerFactoryInterface
{
    public function fromServerDefinition(ServerDefinition $definition): Server;

}