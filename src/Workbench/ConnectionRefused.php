<?php

namespace UniqueWorkbench\SharedUi\Workbench;

use RuntimeException;

/**
 * The account app won't issue a connection token for a write (Connections::post / put): the use isn't approved,
 * the share is unknown, one of the apps doesn't serve the organization… The message is the account app's.
 */
class ConnectionRefused extends RuntimeException
{
}
