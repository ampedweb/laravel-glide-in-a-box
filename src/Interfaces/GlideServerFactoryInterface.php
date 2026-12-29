<?php

namespace AmpedWeb\GlideInABox\Interfaces;

use League\Glide\Server;
use AmpedWeb\GlideInABox\Support\ServerDefinition;

interface GlideServerFactoryInterface
{
    public function fromServerDefinition(ServerDefinition $definition): Server;

}