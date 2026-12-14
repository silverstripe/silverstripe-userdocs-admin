<?php

namespace SilverStripe\UserDocs\Admin;

use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\ModelData;
use SilverStripe\ORM\DataObject;

/**
 * Finds the docs for a class, from the classes that docs name in their frontmatter.
 * The first doc for a class in UserDocsManifest::getLocalisedClassMap() is the main doc for that class.
 * Lookups through parent classes stop before the classes in the generic_classes config.
 */
class UserDocsClassResolver
{
    use Configurable;
    use Injectable;

    /**
     * Classes that are too generic to have docs. Lookups through parent classes stop before these classes.
     */
    private static array $generic_classes = [
        ModelData::class,
        ArrayData::class,
        DataObject::class,
        LeftAndMain::class,
    ];

    /**
     * Get the slugs of the docs that name the class itself, with the main doc first.
     *
     * @return string[]
     */
    public function getSlugsForClass(string $class): array
    {
        $classMap = UserDocsManifest::singleton()->getLocalisedClassMap();
        return $classMap[strtolower(ltrim($class, '\\'))] ?? [];
    }

    /**
     * Get the slug of the main doc for the class.
     * If no doc names the class, the main doc for its nearest parent class that has docs is used.
     */
    public function getSlugForClass(string $class): ?string
    {
        return $this->getFirstSlug($this->getClassWithParents($class));
    }

    /**
     * Get the slug of the main doc for the nearest parent class that has docs. The class itself isn't used.
     */
    public function getSlugForParentClass(string $class): ?string
    {
        $classes = $this->getClassWithParents($class);
        array_shift($classes);
        return $this->getFirstSlug($classes);
    }

    /**
     * Get the slug of the main doc for an admin section.
     * The first of these classes that has docs is used:
     * the admin class, then the model class and its parent classes, then the parent classes of the admin class.
     */
    public function getSlugForAdmin(string $adminClass, ?string $modelClass): ?string
    {
        $classes = [$adminClass];
        // Add the model class and its parent classes
        if ($modelClass !== null) {
            foreach ($this->getClassWithParents($modelClass) as $class) {
                $classes[] = $class;
            }
        }
        // Add the parent classes of the admin class
        $adminParents = $this->getClassWithParents($adminClass);
        array_shift($adminParents);
        foreach ($adminParents as $class) {
            $classes[] = $class;
        }
        return $this->getFirstSlug($classes);
    }

    /**
     * Get the class and its parent classes, nearest first, stopping before the first generic class.
     *
     * @return string[]
     */
    private function getClassWithParents(string $class): array
    {
        $genericClasses = static::config()->get('generic_classes');
        $classes = [];
        foreach (array_reverse(ClassInfo::ancestry($class)) as $ancestor) {
            if (in_array($ancestor, $genericClasses, true)) {
                break;
            }
            $classes[] = $ancestor;
        }
        return $classes;
    }

    /**
     * Get the first slug for the first class that has docs.
     *
     * @param string[] $classes
     */
    private function getFirstSlug(array $classes): ?string
    {
        foreach ($classes as $class) {
            $slugs = $this->getSlugsForClass($class);
            if (!empty($slugs)) {
                return $slugs[0];
            }
        }
        return null;
    }
}
