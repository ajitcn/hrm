<?php

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\ReferenceLanguage;

final class WorkspaceLanguageController extends BaseController
{
    public function save()
    {
        $path = $this->request->getPost('path');
        if (! is_string($path) || preg_match('~\A(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]*\z~', $path) !== 1) {
            $path = '';
        }
        $redirect = redirect()->to(site_url($path));
        $tag = $this->request->getPost('locale');
        if (! is_string($tag) || ! isset(ReferenceLanguage::OPTIONS[$tag])) {
            return $redirect->with('admin_error', 'Choose a reference language from the list.');
        }

        session()->set(ReferenceLanguage::SESSION_KEY, $tag);
        return $redirect;
    }
}
