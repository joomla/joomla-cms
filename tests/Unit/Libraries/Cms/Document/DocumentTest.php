<?php

/**
 * @package     Joomla.UnitTest
 * @subpackage  Document
 *
 * @copyright   (C) 2019 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Tests\Unit\Libraries\Cms\Document;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Document\FactoryInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Document\RawDocument;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\UsesMethod;

/**
 * Test class for Document.
 *
 * @since   4.0.0
 */
#[CoversMethod(Document::class, 'loadRenderer')]
#[UsesMethod(Document::class, 'setType')]
class DocumentTest extends UnitTestCase
{
    /**
     * Resets the static buffer, which setBuffer() changes for all documents
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    protected function tearDown(): void
    {
        Document::$_buffer = null;

        parent::tearDown();
    }

    /**
     * Provides constructor data for test methods
     *
     * @return  array
     *
     * @since   4.0.0
     */
    public static function constructData(): array
    {
        return [
            [
                ['lineend' => "\12"],
                [
                    'lineend'   => "\12",
                    'charset'   => 'utf-8',
                    'language'  => 'en-gb',
                    'direction' => 'ltr',
                    'tab'       => "\11",
                    'link'      => '',
                    'base'      => '',
                ],
            ],
            [
                ['charset' => "euc-jp", 'mediaversion' => '1a2b3c4d'],
                [
                    'lineend'      => "\12",
                    'charset'      => 'euc-jp',
                    'language'     => 'en-gb',
                    'direction'    => 'ltr',
                    'tab'          => "\11",
                    'link'         => '',
                    'base'         => '',
                    'mediaversion' => '1a2b3c4d',
                ],
            ],
            [
                [
                    'language' => "de-de", 'direction' => 'rtl',
                    'tab'      => 'Crazy Tab', 'link' => 'http://joomla.org',
                    'base'     => 'http://base.joomla.org/dir',
                ],
                [
                    'lineend'   => "\12",
                    'charset'   => 'utf-8',
                    'language'  => 'de-de',
                    'direction' => 'rtl',
                    'tab'       => "Crazy Tab",
                    'link'      => 'http://joomla.org',
                    'base'      => 'http://base.joomla.org/dir',
                ],
            ],
        ];
    }

    /**
     * @param   array  $options  Options array to inject
     * @param   array  $expects  Expected data values
     *
     * @return void
     * @since   4.0.0
     */
    #[DataProvider('constructData')]
    public function testInjectingOptionsIntoTheObjectConstructor($options, $expects)
    {
        $document = $this->createDocument($options);

        $this->assertSame($expects['lineend'], $document->_getLineEnd());
        $this->assertSame($expects['charset'], $document->getCharset());
        $this->assertSame($expects['language'], $document->getLanguage());
        $this->assertSame($expects['direction'], $document->getDirection());
        $this->assertSame($expects['tab'], $document->_getTab());
        $this->assertSame($expects['link'], $document->getLink());
        $this->assertSame($expects['base'], $document->getBase());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test retrieving an instance of JDocumentHtml')]
    public function testRetrievingAnInstanceOfTheHtmlDocument()
    {
        $this->assertInstanceOf(
            HtmlDocument::class,
            Document::getInstance('html', $this->getDocumentDependencyMocks())
        );
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test retrieving non-existing JDocument type returns a JDocumentRaw instance')]
    public function testRetrievingANonExistentTypeFetchesARawDocument()
    {
        $type = 'does-not-exist';

        $document = Document::getInstance($type, $this->getDocumentDependencyMocks());

        $this->assertInstanceOf(RawDocument::class, $document);
        $this->assertSame($type, $document->getType());
    }

    /**
     * Provides data for the setter tests
     *
     * @return  array  Setter, setter arguments, getter, getter arguments, expected value
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function setterData(): array
    {
        return [
            'type'                 => ['setType', ['raw'], 'getType', [], 'raw'],
            'buffer'               => ['setBuffer', ['My awesome content'], 'getBuffer', [], 'My awesome content'],
            'generator meta tag'   => ['setMetaData', ['generator', 'My Custom Generator'], 'getMetaData', ['generator'], 'My Custom Generator'],
            'description meta tag' => ['setMetaData', ['description', 'My Description'], 'getMetaData', ['description'], 'My Description'],
            'custom meta tag'      => ['setMetaData', ['myMetaTag', 'myMetaContent'], 'getMetaData', ['myMetaTag'], 'myMetaContent'],
            'charset'              => ['setCharset', ['euc-jp'], 'getCharset', [], 'euc-jp'],
            'language'             => ['setLanguage', ['de-de'], 'getLanguage', [], 'de-de'],
            'direction'            => ['setDirection', ['rtl'], 'getDirection', [], 'rtl'],
            'title'                => ['setTitle', ['My Title'], 'getTitle', [], 'My Title'],
            'base'                 => ['setBase', ['https://www.joomla.org/'], 'getBase', [], 'https://www.joomla.org/'],
            'description'          => ['setDescription', ['My Description'], 'getDescription', [], 'My Description'],
            'link'                 => ['setLink', ['https://www.joomla.org/'], 'getLink', [], 'https://www.joomla.org/'],
            'generator'            => ['setGenerator', ['My Custom Generator'], 'getGenerator', [], 'My Custom Generator'],
            'modified date'        => ['setModifiedDate', ['2026-12-29 12:00:00'], 'getModifiedDate', [], '2026-12-29 12:00:00'],
            'mime encoding'        => ['setMimeEncoding', ['Application/JSON'], 'getMimeEncoding', [], 'application/json'],
            'windows line end'     => ['setLineEnd', ['win'], '_getLineEnd', [], "\15\12"],
            'unix line end'        => ['setLineEnd', ['unix'], '_getLineEnd', [], "\12"],
            'mac line end'         => ['setLineEnd', ['mac'], '_getLineEnd', [], "\15"],
            'custom line end'      => ['setLineEnd', ['special'], '_getLineEnd', [], 'special'],
            'tab'                  => ['setTab', ['  '], '_getTab', [], '  '],
        ];
    }

    /**
     * @param   string  $setter           The setter method
     * @param   array   $arguments        The setter arguments
     * @param   string  $getter           The getter method
     * @param   array   $getterArguments  The getter arguments
     * @param   mixed   $expected         The expected value returned by the getter
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('setterData')]
    #[TestDox('The setter $setter stores the value and returns the document')]
    public function testSetterStoresValueAndReturnsDocument(string $setter, array $arguments, string $getter, array $getterArguments, $expected): void
    {
        $document = $this->createDocument();

        $this->assertSame($document, $document->$setter(...$arguments));
        $this->assertSame($expected, $document->$getter(...$getterArguments));
    }

    /**
     * Provides data for the tests of the add* methods
     *
     * @return  array  Method, list of argument lists (one per call), property, expected property value
     *
     * @since   __DEPLOY_VERSION__
     */
    public static function addMethodData(): array
    {
        $script1 = 'this.document.id();';
        $script2 = 'this.window.close();';
        $style1  = 'div { padding: 0; }';
        $style2  = 'h1 { font-size: 4px; }';

        return [
            'script' => [
                'addScript',
                [['https://www.joomla.org/media/system/js/core.js']],
                '_scripts',
                ['https://www.joomla.org/media/system/js/core.js' => ['type' => 'text/javascript', 'options' => []]],
            ],
            'two script declarations' => [
                'addScriptDeclaration',
                [[$script1], [$script2]],
                '_script',
                ['text/javascript' => [md5($script1) => $script1, md5($script2) => $script2]],
            ],
            'stylesheet' => [
                'addStyleSheet',
                [['https://www.joomla.org/media/system/css/system.css']],
                '_styleSheets',
                ['https://www.joomla.org/media/system/css/system.css' => ['type' => 'text/css', 'options' => []]],
            ],
            'two style declarations' => [
                'addStyleDeclaration',
                [[$style1], [$style2]],
                '_style',
                ['text/css' => [md5($style1) => $style1, md5($style2) => $style2]],
            ],
        ];
    }

    /**
     * @param   string  $method    The add* method
     * @param   array   $calls     The argument lists, one per call
     * @param   string  $property  The property holding the added data
     * @param   array   $expected  The expected property value
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    #[DataProvider('addMethodData')]
    #[TestDox('The method $method stores its data and returns the document')]
    public function testAddMethodStoresDataAndReturnsDocument(string $method, array $calls, string $property, array $expected): void
    {
        $document = $this->createDocument();

        foreach ($calls as $arguments) {
            $this->assertSame($document, $document->$method(...$arguments));
        }

        $this->assertSame($expected, $document->$property);
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getType is null')]
    public function testTheDefaultReturnForGetTypeIsNull()
    {
        $this->assertNull($this->createDocument()->getType());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getBuffer is null')]
    public function testTheDefaultReturnForGetBufferIsNull()
    {
        $this->assertNull($this->createDocument()->getBuffer());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox("Test the default return for getMetaData with 'generator' param")]
    public function testTheDefaultReturnForGetMetaDataWithGenerator()
    {
        $this->assertSame('Joomla! - Open Source Content Management', $this->createDocument()->getMetaData('generator'));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox("Test the default return for getMetaData with 'description' param")]
    public function testTheDefaultReturnForGetMetaDataWithDescription()
    {
        $this->assertEmpty($this->createDocument()->getMetaData('description'));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the return for getMetaData with a custom param and HTTP-Equiv flag true with data not set to HTTP-Equiv')]
    public function testTheReturnForGetMetaDataWithCustomParamAndHttpEquivTrueAndDataNotSet()
    {
        $document = $this->createDocument();

        $document->setMetaData('myMetaTag', 'myMetaContent');

        $this->assertEmpty($document->getMetaData('myMetaTag', true));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the return for getMetaData with a custom param and HTTP-Equiv flag true with data set to HTTP-Equiv')]
    public function testTheReturnForGetMetaDataWithCustomParamAndHttpEquivTrueAndDataSet()
    {
        $document = $this->createDocument();

        $document->setMetaData('myMetaTag', 'myMetaContent', true);

        $this->assertSame('myMetaContent', $document->getMetaData('myMetaTag', true));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the return for getMetaData with a custom param and HTTP-Equiv flag false with data set to HTTP-Equiv')]
    public function testTheReturnForGetMetaDataWithCustomParamAndHttpEquivFalseAndDataNotSet()
    {
        $document = $this->createDocument();

        $document->setMetaData('myMetaTag', 'myMetaContent', true);

        $this->assertEmpty($document->getMetaData('myMetaTag'));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the return for getMetaData with a custom param and HTTP-Equiv flag false with data not set to HTTP-Equiv')]
    public function testTheReturnForGetMetaDataWithCustomParamAndHttpEquivFalseAndDataSet()
    {
        $document = $this->createDocument();

        $document->setMetaData('myMetaTag', 'myMetaContent');

        $this->assertSame('myMetaContent', $document->getMetaData('myMetaTag'));
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getCharset')]
    public function testTheDefaultReturnForGetCharset()
    {
        $this->assertSame('utf-8', $this->createDocument()->getCharset());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getLanguage')]
    public function testTheDefaultReturnForGetLanguage()
    {
        $this->assertSame('en-gb', $this->createDocument()->getLanguage());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getDirection')]
    public function testTheDefaultReturnForGetDirection()
    {
        $this->assertSame('ltr', $this->createDocument()->getDirection());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getTitle')]
    public function testTheDefaultReturnForGetTitle()
    {
        $this->assertEmpty($this->createDocument()->getTitle());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getBase')]
    public function testTheDefaultReturnForGetBase()
    {
        $this->assertEmpty($this->createDocument()->getBase());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getDescription')]
    public function testTheDefaultReturnForGetDescription()
    {
        $this->assertEmpty($this->createDocument()->getDescription());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getLink')]
    public function testTheDefaultReturnForGetLink()
    {
        $this->assertEmpty($this->createDocument()->getLink());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getGenerator')]
    public function testTheDefaultReturnForGetGenerator()
    {
        $this->assertSame('Joomla! - Open Source Content Management', $this->createDocument()->getGenerator());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getModifiedDate')]
    public function testTheDefaultReturnForGetModifiedDate()
    {
        $this->assertEmpty($this->createDocument()->getModifiedDate());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for getMimeEncoding')]
    public function testTheDefaultReturnForGetMimeEncoding()
    {
        $this->assertEmpty($this->createDocument()->getMimeEncoding());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for _getLineEnd')]
    public function testTheDefaultReturnForGetLineEnd()
    {
        $this->assertSame("\12", $this->createDocument()->_getLineEnd());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test the default return for _getTab')]
    public function testTheDefaultReturnForGetTab()
    {
        $this->assertSame("\11", $this->createDocument()->_getTab());
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test that loadRenderer returns the intended object')]
    public function testEnsureLoadRendererReturnsCorrectObjectFromFactory()
    {
        $documentDependencyMocks            = $this->getDocumentDependencyMocks();
        $documentDependencyMocks['factory'] = $this->createMock(FactoryInterface::class);
        $documentDependencyMocks['factory']
            ->expects($this->once())
            ->method('createRenderer');

        $document = $this->createDocument($documentDependencyMocks);

        $document->loadRenderer('head');
    }

    /**
     * @return void
     * @since   4.0.0
     */
    #[TestDox('Test that parse returns an instance of $this')]
    public function testEnsureParseReturnsThisObject()
    {
        $document = $this->createDocument();

        $this->assertSame($document, $document->parse());
    }

    /**
     * Helper function to create a document with mocked dependencies
     *
     * @param   array   $options  Options
     *
     * @return Document
     *
     * @since   4.0.0
     */
    protected function createDocument(array $options = []): Document
    {
        $mergedOptions = array_merge($this->getDocumentDependencyMocks(), $options);

        $object = new Document($mergedOptions);

        return $object;
    }

    /**
     * Helper function to get mocked constructor dependencies of the document
     *
     * @return array
     *
     * @since   4.0.0
     */
    protected function getDocumentDependencyMocks(): array
    {
        return [
            'factory'         => $this->createStub(FactoryInterface::class),
            'webAssetManager' => $this->createStub(WebAssetManager::class),
        ];
    }
}
