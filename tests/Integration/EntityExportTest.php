<?php

namespace Wexample\SymfonyRemoteTraffic\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Wexample\Pseudocode\Parser\ParserContext;
use Wexample\Pseudocode\Resolver\ReflectionInheritanceResolver;
use Wexample\SymfonyApi\Command\ExportEntitiesCommand;
use Wexample\SymfonyPseudocode\Generator\SymfonyPseudocodeGenerator;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;

/**
 * What the package ships of its entity says what its mapping says: exported
 * again from the code, the pseudocode and the json — its table and columns
 * with it, what the Python entity is generated from — come out as they are
 * shipped. A column changed without exporting again fails here, not in the
 * Python process writing the table.
 *
 * To export again, from an app having the package (vendor/wexample/symfony-remote-traffic):
 *
 *     php bin/console pseudocode:generate:pseudocode $PKG/pseudocode $PKG/src -r
 *     php bin/console api:export:entities --source=$PKG/pseudocode/entity --output=$PKG/assets/data/entity --with-orm
 *
 * or by running this test with WEX_EXPORT_ENTITIES=1, which writes them in place.
 */
class EntityExportTest extends KernelTestCase
{
    private const string NAME = 'traffic_call';

    private string $dir;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->dir = sys_get_temp_dir().'/traffic-export-'.uniqid();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    public function testTheShippedExportSaysWhatTheMappingSays(): void
    {
        $package = dirname(__DIR__, 2);
        $source = $package.'/src';
        $entityFile = (new \ReflectionClass(TrafficCall::class))->getFileName();

        // As the pseudocode command does: the members of its parent class read by reflection.
        $generator = new SymfonyPseudocodeGenerator();
        $generator->setParserContext(new ParserContext(new ReflectionInheritanceResolver()));
        $generator->generateFromFileAndSave($entityFile, $source.'/', $this->dir.'/pseudocode/');

        $tester = new CommandTester(new ExportEntitiesCommand(self::$kernel, self::getContainer()->get('doctrine')));
        $tester->execute([
            '--source' => $this->dir.'/pseudocode/entity',
            '--output' => $this->dir.'/json',
            '--'.ExportEntitiesCommand::OPTION_WITH_ORM => true,
        ]);
        $tester->assertCommandIsSuccessful($tester->getDisplay());

        $exported = [
            'pseudocode/entity/'.self::NAME.'.yml' => $this->dir.'/pseudocode/entity/'.self::NAME.'.yml',
            'assets/data/entity/'.self::NAME.'.json' => $this->dir.'/json/'.self::NAME.'.json',
        ];

        if (getenv('WEX_EXPORT_ENTITIES')) {
            foreach ($exported as $shipped => $file) {
                (new Filesystem())->copy($file, $package.'/'.$shipped, true);
            }
        }

        foreach ($exported as $shipped => $file) {
            $this->assertFileEquals($file, $package.'/'.$shipped, $shipped.' is not what the code exports: export it again.');
        }

        $json = json_decode(file_get_contents($exported['assets/data/entity/'.self::NAME.'.json']), true);
        $this->assertSame('remote_traffic_call', $json['orm']['table']);
        $this->assertSame('status_code', $json['orm']['fields']['statusCode']['column']);
        $this->assertTrue($json['orm']['fields']['statusCode']['nullable']);
    }
}
