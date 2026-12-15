<?php

namespace Modules\Mail\Support;

use RuntimeException;

/**
 * DNS could not be asked (no answer, server failure): nothing is known about the records. A name
 * without records is not this: it is an empty list.
 */
class DnsLookupException extends RuntimeException {}
