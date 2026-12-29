<?php

namespace luya\cms\admin\traits;

use luya\cms\admin\helpers\MenuHelper;
use luya\cms\models\Nav;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * Permission checks for the APIs of the page editor.
 *
 * @since 5.1.3
 */
trait PagePermissionTrait
{
    /**
     * The route permission a user needs in order to run the given action.
     *
     * @param string $actionId
     * @return string|null Null if any signed in user is allowed to run the action.
     */
    abstract protected function requiredRoute($actionId);

    /**
     * {@inheritDoc}
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $route = $this->isActionAuthOptional($action->id) ? null : $this->requiredRoute($action->id);

        if ($route !== null && !Yii::$app->adminuser->canRoute($route)) {
            throw new ForbiddenHttpException("Unable to run this action, the permission \"{$route}\" is required.");
        }

        return true;
    }

    /**
     * Ensure the current user is allowed to change the given page.
     *
     * @param Nav|null $nav A page which does not exist has nothing to protect, the action itself has to deal with it.
     * @throws ForbiddenHttpException
     */
    protected function checkPageAccess(?Nav $nav)
    {
        if ($nav && !MenuHelper::canEditPage($nav)) {
            throw new ForbiddenHttpException("Unable to change this page due to permission restrictions.");
        }
    }

    protected function checkContainerAccess($containerId)
    {
        if (!is_scalar($containerId) || !MenuHelper::canUseContainer($containerId)) {
            throw new ForbiddenHttpException("Unable to place a page on this website due to permission restrictions.");
        }
    }

    /**
     * Ensure the current user has the given permission for page blocks.
     *
     * @param int $type One of the `luya\admin\components\Auth::CAN_*` constants.
     * @throws ForbiddenHttpException
     */
    protected function checkBlockAccess($type)
    {
        if (!Yii::$app->adminuser->canApi('api-cms-navitempageblockitem', $type)) {
            throw new ForbiddenHttpException("Unable to change this block due to permission restrictions.");
        }
    }
}
