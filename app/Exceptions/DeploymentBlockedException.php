<?php

namespace App\Exceptions;

use Exception;

/**
 * A deploy, rollback or cancel that can't go ahead right now, with a
 * message written for the user, such as "a deployment is already in
 * progress". Anything else that goes wrong is a real error, not this.
 */
class DeploymentBlockedException extends Exception {}
