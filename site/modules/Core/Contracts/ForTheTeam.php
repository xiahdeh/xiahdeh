<?php

namespace Modules\Core\Contracts;

/**
 * A notification written for the administrators (an update, a security notice, an account to approve), not for the user as a
 * user of the application. It is kept apart from the personal ones in the list of notifications and its e-mail is signed
 * "sent automatically" instead of by a person.
 */
interface ForTheTeam {}
