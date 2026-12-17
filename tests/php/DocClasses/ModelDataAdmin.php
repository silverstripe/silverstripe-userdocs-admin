<?php

namespace SilverStripe\UserDocs\Tests\DocClasses;

use SilverStripe\Dev\TestOnly;
use SilverStripe\Model\ModelData;

/**
 * A test admin class that extends ModelData directly. Admin controllers also have ModelData as a parent class.
 */
class ModelDataAdmin extends ModelData implements TestOnly
{
}
