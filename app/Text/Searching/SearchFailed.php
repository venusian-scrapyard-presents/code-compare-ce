<?php

namespace App\Text\Searching;

use RuntimeException;

/**
 * Something cannot be searched for or put in as it is written. The message is for the user.
 */
class SearchFailed extends RuntimeException {}
