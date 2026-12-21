<?php

declare(strict_types=1);

namespace Stijnhau\GoogleAuthBundle\Account;

enum LinkReason
{
    /**
     * "Sign in with Google" found an unlinked account with the same,
     * trustworthy, email address. Whoever registered that account never had
     * to prove they own the mailbox in every app, so an app may want to drop
     * credentials set up before Google proved it (password, TOTP).
     */
    case EmailMatch;

    /**
     * A signed-in user chose to link a Google account. They already proved
     * they own the account; the Google address can be anything.
     */
    case Explicit;
}
