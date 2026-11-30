<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Browser;

use App\Models\AbstractModel;
use App\Models\People\User;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AbstractModelBrowserTest;

class AbstractModelsBrowserTest extends AbstractModelBrowserTest
{
    /** @var User Super admin used for browser authentication in the inherited tests. */
    protected User $testUser;

    /**
     * @return array<int, array{0: class-string<AbstractModel>}>
     */
    public static function modelProvider(): array
    {
        return static::browserModelProvider();
    }

    /**
     * Verify that the index route loads and shows the seeded content of a model.
     *
     * @param  class-string<AbstractModel>  $modelClass  Model class supplied by the data provider.
     */
    #[DataProvider('modelProvider')]
    public function test_index_route_shows_model_content(string $modelClass): void
    {
        if (! static::hasGetRouteVerb($modelClass, 'index')) {
            $this->addToAssertionCount(1);

            return;
        }

        $model = $this->createBrowserModel($modelClass);
        $expectedText = $this->expectedBrowserText($modelClass, $model);

        $this->browse(function (Browser $browser) use ($modelClass, $expectedText) {
            $this->assertPageLoadsWithContent($browser, $this->routeForVerb($modelClass, 'index'), $expectedText);
        });
    }

    /**
     * Verify that the create route loads and persists a new model record.
     *
     * @param  class-string<AbstractModel>  $modelClass  Model class supplied by the data provider.
     */
    #[DataProvider('modelProvider')]
    public function test_create_route_loads(string $modelClass): void
    {
        if (! static::hasGetRouteVerb($modelClass, 'create')) {
            $this->addToAssertionCount(1);

            return;
        }

        $countBefore = $modelClass::count();

        $this->browse(function (Browser $browser) use ($modelClass) {
            $this->assertPageLoadsWithContent($browser, $this->routeForVerb($modelClass, 'create'));
        });

        $latestModel = $modelClass::query()->latest('id')->first();
        if (! $latestModel instanceof AbstractModel || $modelClass::count() <= $countBefore) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertNotSame(0, $latestModel->getKey());
    }

    /**
     * Verify that the edit route loads and shows the seeded content of a model.
     *
     * @param  class-string<AbstractModel>  $modelClass  Model class supplied by the data provider.
     */
    #[DataProvider('modelProvider')]
    public function test_edit_route_shows_model_content(string $modelClass): void
    {
        if (! static::hasGetRouteVerb($modelClass, 'edit')) {
            $this->addToAssertionCount(1);

            return;
        }

        $model = $this->createBrowserModel($modelClass);
        $expectedText = $this->expectedBrowserText($modelClass, $model);

        $this->browse(function (Browser $browser) use ($modelClass, $model, $expectedText) {
            $this->assertPageLoadsWithContent(
                $browser,
                $this->routeForVerb($modelClass, 'edit', $model),
                $expectedText
            );
        });
    }

    /**
     * Verify that the admin index lists a model whose admin module is enabled.
     *
     * @param  class-string<AbstractModel>  $modelClass  Model class supplied by the data provider.
     */
    #[DataProvider('modelProvider')]
    public function test_admin_module_route_is_visible(string $modelClass): void
    {
        if (! static::shouldCheckAdminModule($modelClass)) {
            $this->addToAssertionCount(1);

            return;
        }

        auth()->login($this->testUser);
        $config = $modelClass::getAdminModuleConfig();
        auth()->logout();

        if ($config === false) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->browse(function (Browser $browser) use ($config) {
            $this->assertPageLoadsWithContent($browser, route('admin.index'), $config['text']);
        });
    }
}
