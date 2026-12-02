<?php

use Illuminate\Support\Facades\Route;

/*
 * Web routes, grouped by who may reach them:
 *   routes/web/site.php      the public marketing website (anyone)
 *   routes/web/guest.php     not signed in (sign in, sign up, password reset)
 *   routes/web/account.php   signed in: verification, invitations, workspace creation and switching
 *   routes/web/workspace.php signed in, verified, inside a workspace: the product itself
 *   routes/web/superadmin.php the platform operator only (no workspace needed)
 */
require __DIR__.'/web/site.php';
require __DIR__.'/web/guest.php';
require __DIR__.'/web/account.php';
require __DIR__.'/web/workspace.php';
require __DIR__.'/web/superadmin.php';
