<?php

namespace Modules\Admin\Domain\Updates;

use RuntimeException;

/** An update that was stopped on purpose: the reason is written so it can be shown to the administrator as it is. */
final class UpdateRefused extends RuntimeException {}
