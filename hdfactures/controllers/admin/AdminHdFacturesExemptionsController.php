<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminHdFacturesExemptionsController extends ModuleAdminController
{
    public function initContent()
    {
        parent::initContent();

        $url = $this->context->link->getAdminLink(
            'AdminModules',
            true,
            [],
            ['configure' => 'hdfactures']
        );
        Tools::redirectAdmin($url . '#hdfactures-exemptions');
    }
}
