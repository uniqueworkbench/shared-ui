<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use RuntimeException;

/**
 * The account app won't issue a person connection token (PersonConnections): the use isn't approved,
 * the person isn't in the organization or doesn't have the provider app there… The message is the
 * account app's, written to show people as is.
 */
class PersonConnectionRefused extends RuntimeException
{
}
