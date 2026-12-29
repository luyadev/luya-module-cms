<?php

namespace cmstests\src\admin\apis;

use cmstests\WebModelTestCase;
use luya\admin\components\Auth;
use luya\cms\admin\apis\AdminController;
use luya\cms\admin\apis\MenuController;
use luya\cms\admin\apis\NavController;
use luya\cms\admin\apis\NavItemBlockController;
use luya\cms\admin\apis\NavItemController;
use luya\cms\admin\apis\NavItemPageBlockItemController;
use luya\cms\admin\apis\NavItemPageController;
use luya\cms\admin\controllers\PageController;
use luya\cms\admin\helpers\MenuHelper;
use luya\cms\admin\Module;
use luya\cms\models\Nav;
use luya\cms\models\NavItem;
use luya\cms\models\NavItemPageBlockItem;
use luya\cms\Website;
use luya\testsuite\scopes\PermissionScope;
use luya\testsuite\traits\CmsDatabaseTableTrait;
use ReflectionClass;
use Throwable;
use yii\caching\ArrayCache;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;

/**
 * The APIs of the page editor must ask for the same permissions as the user interface.
 *
 * Page 1 and its child 4, page 2 and the draft 3. Every page has one language, one version and one block with the same id.
 */
class PagePermissionTest extends WebModelTestCase
{
    use CmsDatabaseTableTrait;

    public const CMS = 'cmsadmin/default/index';
    public const PERMISSIONS = 'cmsadmin/permission/index';
    public const BLOCKS = 'api-cms-navitempageblockitem';
    public const VERSIONS = 'api-cms-navitempage';
    public const PAGE_ROUTES = [Module::ROUTE_PAGE_CREATE, Module::ROUTE_PAGE_UDPATE, Module::ROUTE_PAGE_DELETE];

    private int $authId = 100;

    public function beforeTearDown()
    {
        parent::beforeTearDown();
        unset($_SERVER['REQUEST_METHOD']);
        $this->resetMenuHelper();
    }

    /**
     * The helper keeps the permissions of a request in static properties.
     */
    private function resetMenuHelper()
    {
        foreach ((new ReflectionClass(MenuHelper::class))->getProperties() as $property) {
            $property->setAccessible(true);
            $property->setValue(null, $property->getType() ? [] : null);
        }
    }

    private function runScope(array $routes, array $apis, callable $fn, $isApiUser = 0, $websiteUserIds = '[{"value":0}]')
    {
        PermissionScope::run($this->app, function (PermissionScope $scope) use ($routes, $apis, $fn, $websiteUserIds) {
            $this->app->set('auth', ['class' => Auth::class]);
            $this->resetMenuHelper();
            $this->app->db->createCommand()->update('admin_group', ['is_deleted' => 0])->execute();
            // all permissions exist, only the given ones belong to the group of the user
            foreach ([self::CMS, self::PERMISSIONS, Module::ROUTE_CONFIG, Module::ROUTE_PAGE_DRAFTS, ...self::PAGE_ROUTES] as $route) {
                $id = $this->addPermissionRoute(++$this->authId, $route);
                if (in_array($route, $routes, true)) {
                    $this->assignGroupAuth(1, $id);
                }
            }
            foreach ([self::BLOCKS, self::VERSIONS] as $api) {
                $id = $this->addPermissionApi(++$this->authId, $api);
                if (isset($apis[$api])) {
                    $this->assignGroupAuth(1, $id, ...$apis[$api]);
                }
            }

            $this->createCmsWebsiteFixture([
                1 => ['id' => 1, 'name' => 'default', 'host' => '', 'aliases' => '', 'is_default' => 1, 'is_active' => 1, 'is_deleted' => 0],
            ]);
            $this->app->db->createCommand()->update('cms_website', ['user_ids' => $websiteUserIds, 'group_ids' => '[]'])->execute();
            $this->createCmsNavContainerFixture([
                1 => ['id' => 1, 'name' => 'default', 'alias' => 'default', 'website_id' => 1, 'is_deleted' => 0],
            ]);
            $navs = $items = $pages = $blocks = [];
            foreach ([1 => 0, 2 => 0, 3 => 0, 4 => 1] as $id => $parentId) {
                $navs[$id] = ['id' => $id, 'nav_container_id' => 1, 'parent_nav_id' => $parentId, 'sort_index' => $id, 'is_deleted' => 0, 'is_hidden' => 0, 'is_offline' => 0, 'is_home' => 0, 'is_draft' => (int) ($id === 3)];
                $items[$id] = ['id' => $id, 'nav_id' => $id, 'lang_id' => 1, 'nav_item_type' => 1, 'nav_item_type_id' => $id, 'title' => "Page {$id}", 'alias' => "page-{$id}"];
                $pages[$id] = ['id' => $id, 'nav_item_id' => $id, 'layout_id' => 1, 'version_alias' => 'Initial', 'create_user_id' => 1, 'timestamp_create' => 1];
                $blocks[$id] = ['id' => $id, 'nav_item_page_id' => $id, 'block_id' => 1, 'prev_id' => 0, 'placeholder_var' => 'content', 'sort_index' => 0, 'is_hidden' => 0];
            }
            $this->createCmsNavFixture($navs);
            $this->createCmsNavItemFixture($items);
            $this->createCmsNavItemPageFixture($pages);
            $this->createCmsNavItemPageBlockItemFixture($blocks);
            $this->createCmsNavPermissionFixture();
            $this->createCmsNavItemRedirectFixture();
            $this->createCmsNavItemModuleFixture();
            $this->createCmsPropertyFixture();
            $this->createCmsBlockFixture();
            $this->createCmsBlockGroupFixture();
            $this->createCmsLayoutFixture();
            $this->createCmsLog();
            $this->createAdminTagFixture();
            $this->createAdminTagRelationFixture();

            $fn($scope);
        }, function (PermissionScope $scope) use ($isApiUser) {
            $scope->userFixtureData = ['is_api_user' => $isApiUser];
        });
    }

    private function isAllowed(PermissionScope $scope, $class, $action, array $params = [], array $body = [], $method = 'GET')
    {
        $ids = [NavItemPageBlockItemController::class => self::BLOCKS, NavItemPageController::class => self::VERSIONS];
        $this->app->request->setBodyParams($body);

        try {
            $scope->runControllerAction(new $class($ids[$class] ?? 'api-cms-test', $this->app->getModule('cmsadmin')), $action, $params, $method);
        } catch (ForbiddenHttpException) {
            return false;
        } catch (MethodNotAllowedHttpException $e) {
            throw $e;
        } catch (Throwable) {
            // the permission checks have passed, the action itself does not find the data it needs
        }

        if ($action === 'nav-lang-item' && $this->app->response->hasEventHandlers(Response::EVENT_AFTER_SEND)) {
            // the cache filter collects the output until the response has been sent
            echo 'cached content';
            $this->app->response->trigger(Response::EVENT_AFTER_SEND);
            ob_clean();
        }

        return true;
    }

    public static function dataRoutes()
    {
        $create = Module::ROUTE_PAGE_CREATE;
        $update = Module::ROUTE_PAGE_UDPATE;
        $delete = Module::ROUTE_PAGE_DELETE;

        foreach ([
            [NavController::class, [
                'create-page' => $create, 'create-module' => $create, 'create-redirect' => $create, 'delete' => $delete,
                'update' => $update, 'find-nav-items' => $update, 'get-properties' => $update, 'save-properties' => $update,
                'toggle-hidden' => $update, 'toggle-home' => $update, 'toggle-offline' => $update, 'detail' => $update, 'tags' => $update,
                'save-tags' => $update, 'create-page-item' => $update, 'create-module-item' => $update, 'create-redirect-item' => $update,
                'create-from-page' => $update,
            ]],
            [NavItemController::class, [
                'delete' => $delete, 'nav-lang-item' => $update, 'reload-placeholder' => $update, 'update-item-type-data' => $update,
                'change-page-version-layout' => $update, 'remove-page-version' => $update, 'create-page-version' => $update,
                'update-item' => $update, 'update-page-item' => $update, 'type-page-container' => $update, 'move-to-container' => $update,
                'move-before' => $update, 'move-after' => $update, 'move-to-child' => $update,
            ]],
            [NavItemPageController::class, ['versions' => $update]],
            [MenuController::class, [
                'items' => self::CMS, 'data-permission-tree' => self::PERMISSIONS, 'data-permission-insert' => self::PERMISSIONS,
                'data-permission-insert-inheritance' => self::PERMISSIONS, 'data-permission-delete' => self::PERMISSIONS,
                'data-permission-delete-inheritance' => self::PERMISSIONS, 'data-permission-grant-group' => self::PERMISSIONS,
            ]],
            [AdminController::class, ['dashboard-log' => self::CMS, 'module-controllers' => self::CMS, 'controller-actions' => self::CMS]],
        ] as [$class, $actions]) {
            foreach ($actions as $action => $route) {
                yield (new ReflectionClass($class))->getShortName() . '/' . $action => [$class, $action, $route];
            }
        }
    }

    /**
     * @dataProvider dataRoutes
     */
    public function testActionNeedsPermission($class, $action, $route)
    {
        // no page has the id 99, none of the actions changes something
        $params = array_fill_keys(['id', 'navId', 'navItemId', 'navItemPageId', 'moveItemId', 'droppedOnCatId', 'droppedBeforeItemId', 'droppedAfterItemId', 'droppedOnItemId', 'navItemType', 'langId', 'containerId', 'prevId', 'placeholderVar', 'hiddenStatus', 'homeState', 'offlineStatus', 'module', 'controller'], 99);
        $params['droppedOnCatId'] = 1;
        $body = $route === Module::ROUTE_PAGE_CREATE ? ['nav_container_id' => 1] : [];
        $others = array_diff([self::CMS, self::PERMISSIONS, Module::ROUTE_CONFIG, Module::ROUTE_PAGE_DRAFTS, ...self::PAGE_ROUTES], [$route]);

        $this->runScope($others, [], fn ($scope) => $this->assertFalse($this->isAllowed($scope, $class, $action, $params, $body)));
        $this->runScope([$route], [], fn ($scope) => $this->assertTrue($this->isAllowed($scope, $class, $action, $params, $body)));
        // api users do not get more access than before
        $this->runScope([$route], [], fn ($scope) => $this->assertFalse($this->isAllowed($scope, $class, $action, $params, $body)), 1);
    }

    public function testCachedResponseNeedsPermission()
    {
        $cache = new ArrayCache();
        $read = function ($scope) use ($cache) {
            $this->app->set('cache', $cache);
            return $this->isAllowed($scope, NavItemController::class, 'nav-lang-item', ['navId' => 1, 'langId' => 1]);
        };

        // a refused request must not be stored for the others
        $this->runScope([self::CMS], [], fn ($scope) => $this->assertFalse($read($scope)));
        $this->assertNull($this->app->response->content);

        $this->runScope([Module::ROUTE_PAGE_UDPATE], [], function ($scope) use ($read) {
            $this->assertTrue($read($scope));
            $this->assertNull($this->app->response->content);
            $this->assertTrue($read($scope));
            $this->assertSame('cached content', $this->app->response->content);
        });

        $this->runScope([self::CMS], [], fn ($scope) => $this->assertFalse($read($scope)));
    }

    public function testActionsOfEveryUser()
    {
        $this->runScope([], [], function ($scope) {
            foreach ([
                [NavController::class, 'save-cat-toggle'],
                [NavController::class, 'tree-history'],
                [NavItemController::class, 'last-updates'],
                [NavItemController::class, 'get-nav-item-path', ['navId' => 1]],
                [NavItemController::class, 'get-nav-container-name', ['navId' => 1]],
                [MenuController::class, 'data-menu'],
                [AdminController::class, 'data-blocks'],
                [AdminController::class, 'data-layouts'],
                [AdminController::class, 'config'],
            ] as $call) {
                $this->assertTrue($this->isAllowed($scope, ...$call), $call[1]);
            }
        });
    }

    public function testConfigWrite()
    {
        $write = fn ($scope) => $this->isAllowed($scope, AdminController::class, 'config', [], ['httpExceptionNavId' => 1], 'POST');

        $this->runScope([self::CMS, ...self::PAGE_ROUTES], [], fn ($scope) => $this->assertFalse($write($scope)));
        $this->runScope([Module::ROUTE_CONFIG], [], fn ($scope) => $this->assertTrue($write($scope)));
    }

    public function testCopyNeedsCreatePermission()
    {
        foreach (['deep-page-copy', 'deep-page-copy-as-template'] as $action) {
            $copy = fn ($scope) => $this->isAllowed($scope, NavController::class, $action, [], ['navId' => 1], 'POST');

            $this->runScope([Module::ROUTE_PAGE_UDPATE], [], function ($scope) use ($copy) {
                $this->assertFalse($copy($scope));
                $this->assertEquals(4, Nav::find()->count());
            });
            $this->runScope([Module::ROUTE_PAGE_UDPATE, Module::ROUTE_PAGE_CREATE], [], function ($scope) use ($copy) {
                $this->assertTrue($copy($scope));
                $this->assertEquals(5, Nav::find()->count());
            });
        }
    }

    public function testUpdateCanNotDelete()
    {
        $body = ['is_deleted' => 1];
        $this->runScope([Module::ROUTE_PAGE_UDPATE], [], function ($scope) use ($body) {
            $this->assertFalse($this->isAllowed($scope, NavController::class, 'update', ['id' => 1], $body, 'POST'));
            $this->assertEquals(0, Nav::findOne(1)->is_deleted);
            $this->assertTrue($this->isAllowed($scope, NavController::class, 'update', ['id' => 1], ['layout_file' => 'foo', 'is_deleted' => '0'], 'POST'));
            $this->assertSame('foo', Nav::findOne(1)->layout_file);
        });
        $this->runScope([Module::ROUTE_PAGE_UDPATE, Module::ROUTE_PAGE_DELETE], [], fn ($scope) => $this->assertTrue($this->isAllowed($scope, NavController::class, 'update', ['id' => 1], $body, 'POST')));
    }

    public function testBlockPermissions()
    {
        $calls = [
            'create' => [NavItemPageBlockItemController::class, 'create', [], ['nav_item_page_id' => 1, 'placeholder_var' => 'content'], 'POST'],
            'copy' => [NavItemBlockController::class, 'copy-block-from-stack', [], ['copyBlockId' => 1, 'nav_item_page_id' => 1], 'POST'],
            'update' => [NavItemPageBlockItemController::class, 'update', ['id' => 1], ['is_hidden' => 1], 'PUT'],
            'hide' => [NavItemController::class, 'toggle-block-hidden', ['blockId' => 1, 'hiddenState' => 1]],
            'delete' => [NavItemPageBlockItemController::class, 'delete', ['id' => 1], [], 'DELETE'],
        ];

        foreach ([
            [[true, false, false], ['create', 'copy']],
            [[false, true, false], ['update', 'hide']],
            [[false, false, true], ['delete']],
        ] as [$rights, $allowed]) {
            $this->runScope([Module::ROUTE_PAGE_UDPATE], [self::BLOCKS => $rights], function ($scope) use ($calls, $allowed) {
                foreach ($calls as $name => $call) {
                    $this->assertSame(in_array($name, $allowed, true), $this->isAllowed($scope, ...$call), $name);
                }
            });
        }

        $this->runScope(self::PAGE_ROUTES, [], function ($scope) use ($calls) {
            foreach ($calls + [
                [NavItemPageBlockItemController::class, 'index'],
                [NavItemPageBlockItemController::class, 'view', ['id' => 1]],
                [NavItemPageController::class, 'index'],
                [NavItemPageController::class, 'view', ['id' => 1]],
                [NavItemPageController::class, 'create', [], ['nav_item_id' => 1], 'POST'],
                [NavItemPageController::class, 'update', ['id' => 1], ['version_alias' => 'foo'], 'PUT'],
                [NavItemPageController::class, 'delete', ['id' => 1], [], 'DELETE'],
            ] as $name => $call) {
                $this->assertFalse($this->isAllowed($scope, ...$call), $name);
            }
        });
    }

    private function writes($id)
    {
        return [
            [NavController::class, 'update', ['id' => $id], ['layout_file' => 'foo']],
            [NavController::class, 'deep-page-copy', [], ['navId' => $id]],
            [NavController::class, 'deep-page-copy-as-template', [], ['navId' => $id]],
            [NavController::class, 'save-properties', ['navId' => $id]],
            [NavController::class, 'toggle-hidden', ['navId' => $id, 'hiddenStatus' => 1]],
            [NavController::class, 'toggle-offline', ['navId' => $id, 'offlineStatus' => 1]],
            [NavController::class, 'toggle-home', ['navId' => $id, 'homeState' => 1]],
            [NavController::class, 'save-tags', ['id' => $id]],
            [NavController::class, 'create-page-item', [], ['nav_id' => $id]],
            [NavController::class, 'create-module-item', [], ['nav_id' => $id]],
            [NavController::class, 'create-redirect-item', [], ['nav_id' => $id]],
            [NavController::class, 'create-from-page', [], ['id' => $id]],
            [NavItemController::class, 'update-item-type-data', ['navItemId' => $id]],
            [NavItemController::class, 'change-page-version-layout', [], ['pageItemId' => $id, 'layoutId' => 1, 'alias' => 'foo']],
            [NavItemController::class, 'create-page-version', [], ['navItemId' => $id, 'fromPageId' => $id, 'name' => 'foo']],
            [NavItemController::class, 'update-item', ['navItemId' => $id], ['title' => 'foo']],
            [NavItemController::class, 'update-page-item', ['navItemId' => $id, 'navItemType' => 1], ['title' => 'foo']],
            [NavItemController::class, 'move-to-container', ['moveItemId' => $id, 'droppedOnCatId' => 1]],
            [NavItemController::class, 'move-before', ['moveItemId' => $id, 'droppedBeforeItemId' => 1]],
            [NavItemController::class, 'move-after', ['moveItemId' => $id, 'droppedAfterItemId' => 1]],
            [NavItemController::class, 'move-to-child', ['moveItemId' => $id, 'droppedOnItemId' => $id === 1 ? 99 : 1]],
            [NavItemController::class, 'toggle-block-hidden', ['blockId' => $id, 'hiddenState' => 1]],
            [NavItemBlockController::class, 'copy-block-from-stack', [], ['copyBlockId' => 1, 'nav_item_page_id' => $id]],
            [NavItemPageBlockItemController::class, 'create', [], ['nav_item_page_id' => $id, 'placeholder_var' => 'content'], 'POST'],
            [NavItemPageBlockItemController::class, 'update', ['id' => $id], ['is_hidden' => 1], 'PUT'],
            // moves the block of page 1
            [NavItemPageBlockItemController::class, 'update', ['id' => 1], ['nav_item_page_id' => $id], 'PUT'],
            [NavItemPageController::class, 'create', [], ['nav_item_id' => $id], 'POST'],
            [NavItemPageController::class, 'update', ['id' => $id], ['version_alias' => 'foo'], 'PUT'],
            [NavItemPageController::class, 'delete', ['id' => $id], [], 'DELETE'],
            [NavItemPageBlockItemController::class, 'delete', ['id' => $id], [], 'DELETE'],
            [NavItemController::class, 'remove-page-version', [], ['pageId' => $id]],
            [NavItemController::class, 'delete', ['navItemId' => $id]],
            [NavController::class, 'delete', ['navId' => $id]],
        ];
    }

    private function assertWrites($expected, PermissionScope $scope, $id)
    {
        foreach ($this->writes($id) as $call) {
            $this->assertSame($expected, $this->isAllowed($scope, ...$call), "{$call[1]} of page {$id}");
        }
    }

    public function testPagePermissions()
    {
        $apis = [self::BLOCKS => [true, true, true], self::VERSIONS => [true, true, true]];
        $limit = fn ($navId, $inheritance = 0) => $this->insertRow('cms_nav_permission', ['group_id' => 1, 'nav_id' => $navId, 'inheritance' => $inheritance]);

        // no limits for the group
        $this->runScope(self::PAGE_ROUTES, $apis, fn ($scope) => $this->assertWrites(true, $scope, 2));

        // limited to page 1
        $this->runScope(self::PAGE_ROUTES, $apis, function ($scope) use ($limit) {
            $limit(1);
            $before = $this->contents();
            $this->assertWrites(false, $scope, 2);
            $this->assertWrites(false, $scope, 4);
            $this->assertSame($before, $this->contents());
            $this->assertWrites(true, $scope, 1);
        });

        // limited to page 1 and its children
        $this->runScope(self::PAGE_ROUTES, $apis, function ($scope) use ($limit) {
            $limit(1, 1);
            $this->assertWrites(false, $scope, 2);
            $this->assertWrites(true, $scope, 4);
        });

        // the website belongs to other users
        $this->runScope(self::PAGE_ROUTES, $apis, fn ($scope) => $this->assertWrites(false, $scope, 1), 0, '[{"value":99}]');
    }

    private function addSecondWebsite(bool $allowed)
    {
        $this->insertRow('cms_website', [
            'id' => 2, 'name' => 'other', 'host' => 'other.test', 'aliases' => '', 'is_default' => 0,
            'is_active' => 1, 'is_deleted' => 0, 'user_ids' => $allowed ? '[{"value":0}]' : '[{"value":99}]', 'group_ids' => '[]',
        ]);
        $this->insertRow('cms_nav_container', ['id' => 2, 'name' => 'other', 'alias' => 'other', 'website_id' => 2, 'is_deleted' => 0]);
        Nav::updateAll(['nav_container_id' => 2], ['id' => 2]);
        $this->app->request->setHostInfo('http://default.test');
        $this->app->set('website', ['class' => Website::class]);
        $this->assertEquals(1, $this->app->website->current['id']);
    }

    public function testEditOnSecondWebsite()
    {
        $this->runScope(self::PAGE_ROUTES, [self::BLOCKS => [true, true, true]], function (PermissionScope $scope) {
            $this->addSecondWebsite(true);
            $scope->loginUser();
            $module = $this->app->getModule('cmsadmin');
            $this->assertTrue($module->canSchedule(Nav::class, 'is_hidden', '2'));
            $this->assertTrue($module->canSchedule(NavItemPageBlockItem::class, 'is_hidden', '2'));

            $this->app->request->setBodyParams(['layout_file' => 'other']);
            $this->assertTrue($scope->runControllerAction(new NavController('nav', $module), 'update', ['id' => 2], 'POST'));
            $this->assertSame('other', Nav::findOne(2)->layout_file);
            $this->app->request->setBodyParams(['title' => 'New title']);
            $scope->runControllerAction(new NavItemController('item', $module), 'update-item', ['navItemId' => 2], 'POST');
            $this->assertSame('New title', NavItem::findOne(2)->title);
            $scope->runControllerAction(new NavController('nav', $module), 'toggle-offline', ['navId' => 2, 'offlineStatus' => 1]);
            $this->assertEquals(1, Nav::findOne(2)->is_offline);
            $this->app->request->setBodyParams(['is_hidden' => 1]);
            $scope->runControllerAction(new NavItemPageBlockItemController(self::BLOCKS, $module), 'update', ['id' => 2], 'PUT');
            $this->assertEquals(1, NavItemPageBlockItem::findOne(2)->is_hidden);

            $move = $scope->runControllerAction(new NavItemController('item', $module), 'move-to-container', ['moveItemId' => 4, 'droppedOnCatId' => 2]);
            $this->assertTrue($move['success']);
            $this->assertEquals(2, Nav::findOne(4)->nav_container_id);
        });
    }

    public function testHomepageOnSecondWebsite()
    {
        $this->runScope(self::PAGE_ROUTES, [], function (PermissionScope $scope) {
            $this->addSecondWebsite(true);
            Nav::updateAll(['is_home' => 1], ['id' => 1]);
            Nav::updateAll(['is_home' => 1, 'nav_container_id' => 2, 'parent_nav_id' => 0], ['id' => 4]);
            $controller = new NavController('nav', $this->app->getModule('cmsadmin'));
            $scope->runControllerAction($controller, 'toggle-home', ['navId' => 2, 'homeState' => 1]);
            $this->assertEquals([1, 2], Nav::find()->select('id')->where(['is_home' => 1])->orderBy('id')->column());
        });
    }

    public static function restrictedDestinations()
    {
        yield 'move' => [NavItemController::class, 'move-to-container', ['moveItemId' => 1, 'droppedOnCatId' => 2], []];
        yield 'change container' => [NavController::class, 'update', ['id' => 1], ['nav_container_id' => 2]];
        yield 'change parent only' => [NavController::class, 'update', ['id' => 1], ['parent_nav_id' => 2]];
        $page = ['title' => 'New', 'alias' => 'new', 'lang_id' => 1, 'description' => '', 'layout_id' => 1, 'module_name' => 'cms', 'redirect' => ['type' => 1, 'value' => 1]];
        foreach (['create-page', 'create-module', 'create-redirect'] as $action) {
            yield $action => [NavController::class, $action, [], $page + ['nav_container_id' => 2, 'parent_nav_id' => 0]];
            yield $action . ' under parent' => [NavController::class, $action, [], $page + ['nav_container_id' => 1, 'parent_nav_id' => 2]];
        }
    }

    /**
     * @dataProvider restrictedDestinations
     */
    public function testRestrictedDestination($class, $action, $params, $body)
    {
        $this->runScope(self::PAGE_ROUTES, [], function (PermissionScope $scope) use ($class, $action, $params, $body) {
            $this->addSecondWebsite(false);
            $before = $this->contents();
            $this->app->request->setBodyParams($body);
            try {
                $scope->runControllerAction(new $class('nav', $this->app->getModule('cmsadmin')), $action, $params, $body ? 'POST' : 'GET');
                $this->fail('Expected the destination website to be refused.');
            } catch (ForbiddenHttpException) {
                $this->assertSame($before, $this->contents());
            }
        });
    }

    private function contents()
    {
        $contents = [];
        foreach (['cms_nav', 'cms_nav_item', 'cms_nav_item_page', 'cms_nav_item_page_block_item'] as $table) {
            $contents[$table] = $this->app->db->createCommand("SELECT * FROM {$table}")->queryAll();
        }
        return $contents;
    }

    /**
     * @runInSeparateProcess
     */
    public function testTemplateDestination()
    {
        foreach ([false, true] as $canOpenTemplates) {
            $routes = [Module::ROUTE_PAGE_UDPATE, Module::ROUTE_PAGE_CREATE];
            if ($canOpenTemplates) {
                $routes[] = Module::ROUTE_PAGE_DRAFTS;
            }
            $this->runScope($routes, [], function ($scope) use ($canOpenTemplates) {
                $scope->loginUser();
                $html = (new PageController('page', $this->app->getModule('cmsadmin')))->actionUpdate();
                $this->assertStringContainsString('createDeepPageCopy()', $html);
                $this->assertStringContainsString('createDeepPageCopyAsTemplate(' . json_encode($canOpenTemplates) . ')', $html);
            });
        }
    }

    public function testDrafts()
    {
        $apis = [self::BLOCKS => [true, true, true], self::VERSIONS => [true, true, true]];

        $this->runScope(self::PAGE_ROUTES, $apis, fn ($scope) => $this->assertWrites(false, $scope, 3));
        $this->runScope([Module::ROUTE_PAGE_DRAFTS, ...self::PAGE_ROUTES], $apis, function ($scope) {
            // drafts are not part of the page permissions
            $this->insertRow('cms_nav_permission', ['group_id' => 1, 'nav_id' => 1, 'inheritance' => 0]);
            $this->assertTrue($this->isAllowed($scope, NavItemPageBlockItemController::class, 'update', ['id' => 3], ['is_hidden' => 1], 'PUT'));
        });
    }

    public function testScheduler()
    {
        $module = $this->app->getModule('cmsadmin');

        $this->runScope([Module::ROUTE_PAGE_UDPATE], [self::BLOCKS => [false, true, false]], function ($scope) use ($module) {
            $scope->loginUser();
            $this->insertRow('cms_nav_permission', ['group_id' => 1, 'nav_id' => 1, 'inheritance' => 0]);

            $this->assertTrue($module->canSchedule(Nav::class, 'is_hidden', '1'));
            $this->assertTrue($module->canSchedule(Nav::class, 'is_offline', '1'));
            $this->assertTrue($module->canSchedule(NavItemPageBlockItem::class, 'is_hidden', '1'));

            $this->assertFalse($module->canSchedule(Nav::class, 'is_deleted', '1'));
            $this->assertFalse($module->canSchedule(NavItemPageBlockItem::class, 'json_config_values', '1'));
            $this->assertFalse($module->canSchedule(Nav::class, 'is_hidden', '2'));
            $this->assertFalse($module->canSchedule(NavItemPageBlockItem::class, 'is_hidden', '2'));
            $this->assertFalse($module->canSchedule(Nav::class, 'is_hidden', '99'));
        });

        $this->runScope([Module::ROUTE_PAGE_CREATE], [self::BLOCKS => [true, false, true]], function ($scope) use ($module) {
            $scope->loginUser();
            $this->assertFalse($module->canSchedule(Nav::class, 'is_hidden', '1'));
            $this->assertFalse($module->canSchedule(NavItemPageBlockItem::class, 'is_hidden', '1'));
        });
    }
}
