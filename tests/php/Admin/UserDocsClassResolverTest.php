<?php

namespace SilverStripe\UserDocs\Tests\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Admin\AdminController;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\ModelData;
use SilverStripe\ORM\DataObject;
use SilverStripe\UserDocs\Admin\UserDocsClassResolver;
use SilverStripe\UserDocs\Admin\UserDocsManifest;
use SilverStripe\UserDocs\Tests\Admin\UserDocsClassResolverTest\StubUserDocsManifest;
use SilverStripe\UserDocs\Tests\DocClasses\ArrayDataRecord;
use SilverStripe\UserDocs\Tests\DocClasses\BaseAdmin;
use SilverStripe\UserDocs\Tests\DocClasses\BaseRecord;
use SilverStripe\UserDocs\Tests\DocClasses\ChildAdmin;
use SilverStripe\UserDocs\Tests\DocClasses\ChildRecord;
use SilverStripe\UserDocs\Tests\DocClasses\DataObjectRecord;
use SilverStripe\UserDocs\Tests\DocClasses\LeftAndMainAdmin;
use SilverStripe\UserDocs\Tests\DocClasses\ModelDataAdmin;
use SilverStripe\UserDocs\Tests\DocClasses\ModelDataChildRecord;
use SilverStripe\UserDocs\Tests\DocClasses\ModelDataRecord;
use SilverStripe\UserDocs\Tests\DocClasses\OtherRecord;
use SilverStripe\UserDocs\Tests\DocClasses\ParentRecord;
use SilverStripe\UserDocs\Tests\DocClasses\UnmappedRecord;

class UserDocsClassResolverTest extends SapphireTest
{
    public static function provideGetSlugsForClass(): array
    {
        return [
            'class with docs' => [
                'class' => ChildRecord::class,
                'expected' => ['child/primary', 'child/other'],
            ],
            'class name with a leading backslash and a different case' => [
                'class' => '\\' . strtoupper(ChildRecord::class),
                'expected' => ['child/primary', 'child/other'],
            ],
            'docs for parent classes are not used' => [
                'class' => UnmappedRecord::class,
                'expected' => [],
            ],
        ];
    }

    #[DataProvider('provideGetSlugsForClass')]
    public function testGetSlugsForClass(string $class, array $expected): void
    {
        $this->useClassMap([
            ChildRecord::class => ['child/primary', 'child/other'],
            ParentRecord::class => ['parent'],
        ]);

        $this->assertSame($expected, UserDocsClassResolver::singleton()->getSlugsForClass($class));
    }

    public static function provideGetSlugForClass(): array
    {
        return [
            'class with docs uses its main doc' => [
                'class' => ChildRecord::class,
                'expected' => 'child/primary',
            ],
            'class without docs uses its nearest parent class' => [
                'class' => UnmappedRecord::class,
                'expected' => 'child/primary',
            ],
            'parent classes are skipped until one has docs' => [
                'class' => ParentRecord::class,
                'expected' => 'base',
            ],
            'class with no docs for it or its parent classes' => [
                'class' => OtherRecord::class,
                'expected' => null,
            ],
            'class that does not exist' => [
                'class' => 'Missing\\NotAClass',
                'expected' => null,
            ],
        ];
    }

    #[DataProvider('provideGetSlugForClass')]
    public function testGetSlugForClass(string $class, ?string $expected): void
    {
        $this->useClassMap([
            ChildRecord::class => ['child/primary', 'child/other'],
            BaseRecord::class => ['base'],
        ]);

        $this->assertSame($expected, UserDocsClassResolver::singleton()->getSlugForClass($class));
    }

    public static function provideGetSlugForParentClass(): array
    {
        return [
            'the class itself is not used' => [
                'class' => ChildRecord::class,
                'expected' => 'base',
            ],
            'nearest parent class with docs' => [
                'class' => UnmappedRecord::class,
                'expected' => 'child/primary',
            ],
            'class with no parent class' => [
                'class' => BaseRecord::class,
                'expected' => null,
            ],
        ];
    }

    #[DataProvider('provideGetSlugForParentClass')]
    public function testGetSlugForParentClass(string $class, ?string $expected): void
    {
        $this->useClassMap([
            ChildRecord::class => ['child/primary', 'child/other'],
            BaseRecord::class => ['base'],
        ]);

        $this->assertSame($expected, UserDocsClassResolver::singleton()->getSlugForParentClass($class));
    }

    public static function provideGetSlugForAdmin(): array
    {
        return [
            'admin class is used first' => [
                'classMap' => [
                    ChildAdmin::class => ['admin'],
                    ChildRecord::class => ['record'],
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => ChildRecord::class,
                'expected' => 'admin',
            ],
            'model class is used before the parent classes of the admin class' => [
                'classMap' => [
                    ChildRecord::class => ['record/primary', 'record/other'],
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => ChildRecord::class,
                'expected' => 'record/primary',
            ],
            'parent classes of the model class are used' => [
                'classMap' => [
                    BaseRecord::class => ['base-record'],
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => ChildRecord::class,
                'expected' => 'base-record',
            ],
            'parent classes of the admin class are used last' => [
                'classMap' => [
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => ChildRecord::class,
                'expected' => 'base-admin',
            ],
            'no model class' => [
                'classMap' => [
                    ChildRecord::class => ['record'],
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => null,
                'expected' => 'base-admin',
            ],
            'model class that does not exist' => [
                'classMap' => [
                    BaseAdmin::class => ['base-admin'],
                ],
                'modelClass' => 'Missing\\NotAClass',
                'expected' => 'base-admin',
            ],
            'no docs for the admin or the model' => [
                'classMap' => [
                    OtherRecord::class => ['other'],
                ],
                'modelClass' => ChildRecord::class,
                'expected' => null,
            ],
        ];
    }

    #[DataProvider('provideGetSlugForAdmin')]
    public function testGetSlugForAdmin(array $classMap, ?string $modelClass, ?string $expected): void
    {
        $this->useClassMap($classMap);

        $slug = UserDocsClassResolver::singleton()->getSlugForAdmin(ChildAdmin::class, $modelClass);

        $this->assertSame($expected, $slug);
    }

    public static function provideGenericClassDocs(): array
    {
        return [
            'doc for DataObject' => [DataObject::class],
            'doc for ModelData' => [ModelData::class],
            'doc for ArrayData' => [ArrayData::class],
        ];
    }

    #[DataProvider('provideGenericClassDocs')]
    public function testGetSlugForClassStopsAtGenericClasses(string $genericClass): void
    {
        $this->useClassMap([$genericClass => ['generic']]);
        $resolver = UserDocsClassResolver::singleton();

        $this->assertNull($resolver->getSlugForClass(DataObjectRecord::class));
        $this->assertNull($resolver->getSlugForClass(ArrayDataRecord::class));
        $this->assertNull($resolver->getSlugForClass(ModelDataRecord::class));
        $this->assertNull($resolver->getSlugForClass($genericClass));
    }

    public function testGetSlugForClassWithModelData(): void
    {
        $this->useClassMap([
            ModelDataRecord::class => ['model'],
            ModelData::class => ['generic'],
        ]);
        $resolver = UserDocsClassResolver::singleton();

        $this->assertSame('model', $resolver->getSlugForClass(ModelDataRecord::class));
        $this->assertSame('model', $resolver->getSlugForClass(ModelDataChildRecord::class));
    }

    #[DataProvider('provideGenericClassDocs')]
    public function testGetSlugForParentClassStopsAtGenericClasses(string $genericClass): void
    {
        $this->useClassMap([$genericClass => ['generic']]);
        $resolver = UserDocsClassResolver::singleton();

        $this->assertNull($resolver->getSlugForParentClass(DataObjectRecord::class));
        $this->assertNull($resolver->getSlugForParentClass(ArrayDataRecord::class));
        $this->assertNull($resolver->getSlugForParentClass(ModelDataRecord::class));
        $this->assertNull($resolver->getSlugForParentClass(ModelDataChildRecord::class));
    }

    public function testGetSlugForClassStopsAtConfiguredGenericClass(): void
    {
        Config::modify()->merge(UserDocsClassResolver::class, 'generic_classes', [ModelDataRecord::class]);
        $this->useClassMap([ModelDataRecord::class => ['model']]);
        $resolver = UserDocsClassResolver::singleton();

        $this->assertNull($resolver->getSlugForClass(ModelDataRecord::class));
        $this->assertNull($resolver->getSlugForClass(ModelDataChildRecord::class));
    }

    public function testGetSlugForParentClassWithModelData(): void
    {
        $this->useClassMap([
            ModelDataRecord::class => ['model'],
            ModelData::class => ['generic'],
        ]);

        $slug = UserDocsClassResolver::singleton()->getSlugForParentClass(ModelDataChildRecord::class);

        $this->assertSame('model', $slug);
    }

    public function testGetSlugForAdminStopsAtGenericClasses(): void
    {
        // Both classes extend ModelData directly, so the lookup can only reach ModelData
        $this->useClassMap([ModelData::class => ['generic']]);

        $slug = UserDocsClassResolver::singleton()->getSlugForAdmin(ModelDataAdmin::class, ModelDataRecord::class);

        $this->assertNull($slug);
    }

    public function testGetSlugForAdminStopsAtLeftAndMain(): void
    {
        $this->useClassMap([
            LeftAndMain::class => ['generic'],
            AdminController::class => ['above-generic'],
        ]);

        $slug = UserDocsClassResolver::singleton()->getSlugForAdmin(LeftAndMainAdmin::class, null);

        $this->assertNull($slug);
    }

    public function testGetSlugForAdminWithLeftAndMain(): void
    {
        $this->useClassMap([
            LeftAndMainAdmin::class => ['admin'],
            LeftAndMain::class => ['generic'],
        ]);

        $slug = UserDocsClassResolver::singleton()->getSlugForAdmin(LeftAndMainAdmin::class, null);

        $this->assertSame('admin', $slug);
    }

    public function testGetSlugForAdminWithModelData(): void
    {
        $this->useClassMap([
            ModelDataRecord::class => ['model'],
            ModelData::class => ['generic'],
        ]);

        $slug = UserDocsClassResolver::singleton()->getSlugForAdmin(ModelDataAdmin::class, ModelDataChildRecord::class);

        $this->assertSame('model', $slug);
    }

    /**
     * Use a manifest with the given slugs for each class.
     *
     * @param array $classMap Lists of slugs keyed by class name
     */
    private function useClassMap(array $classMap): void
    {
        Injector::inst()->registerService(
            new StubUserDocsManifest(array_change_key_case($classMap, CASE_LOWER)),
            UserDocsManifest::class
        );
    }
}
