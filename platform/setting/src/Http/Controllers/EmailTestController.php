<?php

namespace Alphasky\Setting\Http\Controllers;

use Alphasky\Base\Facades\EmailHandler;
use Alphasky\Base\Http\Controllers\BaseController;
use Alphasky\Setting\Http\Requests\EmailSendTestRequest;
use Throwable;

class EmailTestController extends BaseController
{
    public function __invoke(EmailSendTestRequest $request)
    {
        try {
            $id = $request->input('template') ?: 'core.setting.test';
            $parts = is_string($id) ? explode('.', $id) : [];
            if (count($parts) !== 3) abort(422);
            [$type, $module, $template] = $parts;
            $registered = EmailHandler::getTemplates()[$type][$module]['templates'][$template] ?? null;
            if (! $registered) abort(422);
            // Layout fragments have no subject. Send them as part of the registered test message.
            if (empty($registered['subject'])) [$type, $module, $template] = ['core', 'setting', 'test'];
            $sent = EmailHandler::setModule($module)->sendUsingTemplate($template, $request->input('email'), [], true, $type);
            if (! $sent) abort(422);

            return $this->httpResponse()->setMessage(trans('core/setting::setting.test_email_send_success'));
        } catch (Throwable $exception) {
            return $this->httpResponse()->setError()->setMessage($exception->getMessage());
        }
    }
}
