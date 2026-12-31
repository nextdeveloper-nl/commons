<?php

namespace NextDeveloper\Commons\Exceptions;

use NextDeveloper\I18n\Helpers\i18n;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Raised when a domain can not be added to, or verified for, an account because of who owns it. Unlike the
 * generic exceptions, the specific reason is the message itself, so clients can show it as it is.
 */
class DomainOwnershipException extends AbstractCommonsException
{
    protected $defaultMessage = 'This domain can not be added to your account.';

    public function __construct($message, protected int $status = 422)
    {
        parent::__construct($message);
    }

    public function render($request = null)
    {
        $me = UserHelper::me();

        $message = $me ? i18n::t($this->message, $me->common_language_id) : $this->message;

        return $this->setStatusCode($this->status)->withArray([
            'status' => $this->status,
            'message' => $message,
            'helper' => 'Error message is: '.$message,
        ]);
    }
}
