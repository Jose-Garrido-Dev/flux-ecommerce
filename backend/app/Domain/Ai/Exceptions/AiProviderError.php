<?php

namespace App\Domain\Ai\Exceptions;

use RuntimeException;

/** El proveedor respondió con error o no respondió. El mensaje ya viene en español y sin la clave. */
class AiProviderError extends RuntimeException {}
