<?php

namespace App\Tests;

use App\Entity\Car;
use App\Form\CarType;
use App\Tests\Support\RentalTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CarImageUploadTest extends RentalTestCase
{
    public function testFileThatIsNotAnImageIsRejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, '<?php echo "test";');

        try {
            $form = static::getContainer()->get('form.factory')->create(CarType::class, new Car(), ['csrf_protection' => false]);
            $form->submit(['mainImage' => new UploadedFile($path, 'zdjecie.jpg', 'image/jpeg', null, true)], false);

            self::assertGreaterThan(0, $form->get('mainImage')->getErrors()->count());
        } finally {
            unlink($path);
        }
    }
}
