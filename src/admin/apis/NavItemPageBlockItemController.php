<?php

namespace luya\cms\admin\apis;

use luya\admin\base\RestActiveController;
use luya\admin\components\Auth;
use luya\cms\admin\traits\PagePermissionTrait;
use luya\cms\models\NavItemPage;
use Yii;

/**
 * NavItemPageBLockItem api represents the cms_nav_item_page_block_item table api.
 *
 * @author Basil Suter <basil@nadar.io>
 * @since 1.0.0
 */
class NavItemPageBlockItemController extends RestActiveController
{
    use PagePermissionTrait;

    public $modelClass = 'luya\cms\models\NavItemPageBlockItem';

    /**
     * {@inheritDoc}
     */
    public function actionPermissions()
    {
        return [
            'index' => Auth::CAN_VIEW,
            'view' => Auth::CAN_VIEW,
            'create' => Auth::CAN_CREATE,
            'update' => Auth::CAN_UPDATE,
            'delete' => Auth::CAN_DELETE,
        ];
    }

    /**
     * {@inheritDoc}
     */
    protected function requiredRoute($actionId)
    {
        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function checkAccess($action, $model = null, $params = [])
    {
        parent::checkAccess($action, $model, $params);

        if (in_array($action, ['create', 'update', 'delete'], true)) {
            $this->checkPageAccess($model?->navItemPage?->forceNavItem?->nav);
            $this->checkPageAccess(NavItemPage::findOne(Yii::$app->request->getBodyParam('nav_item_page_id'))?->forceNavItem?->nav);
        }
    }
}
