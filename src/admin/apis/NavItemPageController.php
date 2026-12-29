<?php

namespace luya\cms\admin\apis;

use luya\admin\base\RestActiveController;
use luya\admin\components\Auth;
use luya\cms\admin\Module;
use luya\cms\admin\traits\PagePermissionTrait;
use luya\cms\models\NavItem;
use luya\cms\models\NavItemPage;
use Yii;

/**
 * NavItemPageItem api represents the cms_nav_item_page table api.
 *
 * @author Martin Petrasch <martin.petrasch@zephir.ch>
 * @since 1.0.1
 */
class NavItemPageController extends RestActiveController
{
    use PagePermissionTrait;

    public $modelClass = 'luya\cms\models\NavItemPage';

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
        return $actionId === 'versions' ? Module::ROUTE_PAGE_UDPATE : null;
    }

    /**
     * {@inheritDoc}
     */
    public function checkAccess($action, $model = null, $params = [])
    {
        parent::checkAccess($action, $model, $params);

        if (in_array($action, ['create', 'update', 'delete'], true)) {
            $this->checkPageAccess($model?->forceNavItem?->nav);
            $this->checkPageAccess(NavItem::findOne(Yii::$app->request->getBodyParam('nav_item_id'))?->nav);
        }
    }

    /**
     * Returns all versions/pages for a given navItemId
     *
     * @param $navItemId
     * @return array
     */
    public function actionVersions($navItemId)
    {
        return NavItemPage::find()->where(['nav_item_id' => $navItemId])->asArray()->all();
    }
}
