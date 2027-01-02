<?php

namespace App\Exceptions;

/** X rechazó el refresh token o el acceso: hay que volver a autorizar (xbookmarks:authorize). */
class XAuthorizationLostException extends XBookmarksException
{
}
