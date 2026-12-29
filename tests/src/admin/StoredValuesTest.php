<?php

namespace cmstests\src\admin;

use cmstests\WebModelTestCase;
use luya\admin\components\Auth;
use luya\cms\admin\aws\BlockPagesActiveWindow;
use luya\cms\admin\controllers\PageController;
use luya\cms\admin\Module;
use luya\cms\frontend\blocks\MirrorLanguageBlock;
use luya\cms\models\Block;
use luya\cms\models\Log;
use luya\testsuite\scopes\PermissionScope;
use luya\testsuite\traits\CmsDatabaseTableTrait;

/**
 * The names of pages, blocks, languages and versions are text, they must not become markup or a template in the admin.
 *
 * @runTestsInSeparateProcesses
 */
class StoredValuesTest extends WebModelTestCase
{
    use CmsDatabaseTableTrait;

    public const NAME = '<b>name</b> {{ 1 + 1 }}';
    public const ENCODED = '&lt;b&gt;name&lt;/b&gt; {{ 1 + 1 }}';

    private function createFixtures()
    {
        // the messages are only loaded for another language than en-US
        $this->app->language = 'en';
        $this->createAdminLangFixture([1 => ['id' => 1, 'name' => self::NAME, 'short_code' => 'en', 'is_default' => 1, 'is_deleted' => 0]]);
        $this->createCmsNavFixture([1 => ['id' => 1, 'nav_container_id' => 1, 'parent_nav_id' => 0, 'is_deleted' => 0, 'is_hidden' => 0, 'is_offline' => 0]]);
        $this->createCmsNavItemFixture([1 => ['id' => 1, 'nav_id' => 1, 'lang_id' => 1, 'title' => self::NAME, 'alias' => 'name', 'nav_item_type' => 1, 'nav_item_type_id' => 1]]);
        $this->createCmsNavItemPageFixture([1 => ['id' => 1, 'nav_item_id' => 1, 'version_alias' => self::NAME]]);
        $this->createCmsNavItemPageBlockItemFixture([1 => ['id' => 1, 'nav_item_page_id' => 1, 'block_id' => 1, 'placeholder_var' => 'content', 'is_hidden' => 0]]);
        $this->createCmsBlockFixture([1 => ['id' => 1, 'class' => MirrorLanguageBlock::class, 'group_id' => 1]]);
    }

    public function testLog()
    {
        $this->createFixtures();
        $this->createCmsLog();

        foreach (['is_insertion', 'is_update', 'is_deletion'] as $type) {
            $log = new Log([$type => 1, 'table_name' => 'cms_nav_item', 'row_id' => 1]);
            $this->assertStringContainsString('<strong>' . self::ENCODED . '</strong>', $log->getAction());
        }

        // the ui must not compile the messages
        $view = file_get_contents($this->app->getModule('cmsadmin')->getBasePath() . '/views/default/index.php');
        $this->assertStringContainsString('ng-bind-html="log.action', $view);
        $this->assertStringNotContainsString('compile-html', $view);
    }

    public function testBlockPages()
    {
        $this->createFixtures();

        $window = new BlockPagesActiveWindow(['ngRestModelClass' => Block::class]);
        $window->setItemId(1);
        $html = $window->index();

        $this->assertSame(3, substr_count($html, 'ng-non-bindable>' . self::ENCODED . '<'));
        $this->assertSame(3, substr_count($html, 'name'  . '&lt;'));
    }

    public function testMirrorLanguageBlock()
    {
        $this->createFixtures();

        $block = new MirrorLanguageBlock();
        $block->setVarValues(['language' => 1]);

        // twig renders the return value of admin()
        $this->assertStringContainsString('&lt;b&gt;name&lt;/b&gt;', $block->admin());
        $this->assertStringNotContainsString('{', $block->admin());
    }

    /**
     * An action the api refuses must not be offered.
     */
    public function testPageEditor()
    {
        foreach ([false, true] as $allowed) {
            PermissionScope::run($this->app, function (PermissionScope $scope) use ($allowed) {
                $this->app->set('auth', ['class' => Auth::class]);
                $scope->createAndAllowRoute($allowed ? Module::ROUTE_PAGE_CREATE : 'none');
                $scope->createAndAllowApi('api-cms-navitempageblockitem', true, $allowed, true);
                $scope->loginUser();

                $html = (new PageController('page', $this->app->getModule('cmsadmin')))->actionUpdate();

                foreach (['togglePageSettingsOverlay(4)', 'togglePageSettingsOverlay(8)', 'createDeepPageCopy()', 'createDeepPageCopyAsTemplate(false)', 'toggleEdit()'] as $call) {
                    $this->assertSame($allowed, str_contains($html, $call), $call);
                }
            });
        }
    }
}
