<?php

declare(strict_types=1);

namespace App\Project\Git\Exception;

use RuntimeException;

/** Mensagem pública da consulta local. O stderr do Git pode revelar caminhos, URLs e credenciais. */
final class GitReadException extends RuntimeException {}
