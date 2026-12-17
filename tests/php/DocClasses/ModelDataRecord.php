<?php

namespace SilverStripe\UserDocs\Tests\DocClasses;

use SilverStripe\Dev\TestOnly;
use SilverStripe\Model\ModelData;

/**
 * A test model class, like a report, that is not a DataObject.
 */
class ModelDataRecord extends ModelData implements TestOnly
{
}
