<?php

namespace services\Record;

use CatalogConnection;
use Grouping_Record;
use Library;
use MarcRecordDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Record_AJAX;
use RecordDriverFactory;
use ReflectionMethod;
use stdClass;
use User;
use UserAccount;

class HyperholdTests extends TestCase {
	private const RECORD_ID = 'ils:phpunit-hyperhold';
	private const RECORD_TYPE = 'ils';
	private const FORMAT = 'PHPUnit Format';

	private $originalLibrary;
	private $originalIndexingProfiles;
	private $originalRequest;

	public function __construct(string $name) {
		parent::__construct($name);
		require_once __DIR__ . '/../../../../../code/web/services/Record/AJAX.php';
		require_once __DIR__ . '/../../../../../code/web/RecordDrivers/RecordDriverFactory.php';
		require_once __DIR__ . '/../../../../../code/web/sys/Grouping/Record.php';
		require_once __DIR__ . '/../../../../../code/web/sys/LibraryLocation/Library.php';
		require_once __DIR__ . '/../../../../../code/web/sys/Account/User.php';
	}

	protected function setUp(): void {
		parent::setUp();
		global $library;
		global $indexingProfiles;
		$this->originalLibrary = $library;
		$this->originalIndexingProfiles = $indexingProfiles;
		$this->originalRequest = $_REQUEST;
	}

	protected function tearDown(): void {
		global $library;
		global $indexingProfiles;
		$library = $this->originalLibrary;
		$indexingProfiles = $this->originalIndexingProfiles;
		$_REQUEST = $this->originalRequest;
		unset(RecordDriverFactory::$recordDrivers[self::RECORD_ID]);
		UserAccount::$isLoggedIn = null;
		UserAccount::$primaryUserData = null;
		parent::tearDown();
	}

	//Sets the library and indexing profile globals used to resolve the hold type for a format
	private function setupHoldTypeConfiguration(?string $formatHoldType, int $treatBibOrItemHoldsAs = 1): void {
		global $library;
		global $indexingProfiles;

		$library = new Library();
		$library->treatBibOrItemHoldsAs = $treatBibOrItemHoldsAs;

		$formatMap = [];
		if ($formatHoldType !== null) {
			$formatMapValue = new stdClass();
			$formatMapValue->format = self::FORMAT;
			$formatMapValue->holdType = $formatHoldType;
			$formatMap[] = $formatMapValue;
		}
		$indexingProfile = new stdClass();
		$indexingProfile->formatMap = $formatMap;
		$indexingProfiles = [self::RECORD_TYPE => $indexingProfile];
	}

	//RecordDriverFactory caches drivers by id, so a mock driver can be injected without Solr or the ILS
	private function injectRecordDriver(bool $isValid = true, bool $hasVolumes = false, bool $treatVolumeHoldsAsItemHolds = false): void {
		$relatedRecord = $this->createStub(Grouping_Record::class);
		$relatedRecord->method('getUnsuppressedVolumeData')->willReturn($hasVolumes ? [new stdClass()] : []);

		$catalogDriver = $this->createStub(CatalogConnection::class);
		$catalogDriver->method('treatVolumeHoldsAsItemHolds')->willReturn($treatVolumeHoldsAsItemHolds);

		$recordDriver = $this->createStub(MarcRecordDriver::class);
		$recordDriver->method('isValid')->willReturn($isValid);
		$recordDriver->method('getRecordType')->willReturn(self::RECORD_TYPE);
		$recordDriver->method('getPrimaryFormat')->willReturn(self::FORMAT);
		$recordDriver->method('getRelatedRecord')->willReturn($relatedRecord);
		$recordDriver->method('getCatalogDriver')->willReturn($catalogDriver);

		RecordDriverFactory::$recordDrivers[self::RECORD_ID] = $recordDriver;
	}

	private function getHyperholdRecordHoldType(string $recordId): string {
		$method = new ReflectionMethod(Record_AJAX::class, 'getHyperholdRecordHoldType');
		return $method->invoke(new Record_AJAX(), $recordId);
	}

	private function loginUser(User $user): void {
		UserAccount::$isLoggedIn = true;
		UserAccount::$primaryUserData = $user;
	}

	public static function formatHoldTypeProvider(): array {
		return [
			'bib format' => ['bib', 1, 'bib'],
			'item format' => ['item', 1, 'item'],
			'none format' => ['none', 1, 'none'],
			'either format using format setting' => ['either', 1, 'bib'],
			'either format treated as bib' => ['either', 2, 'bib'],
			'either format treated as item' => ['either', 3, 'item'],
			'format missing from format map' => [null, 1, 'bib'],
		];
	}

	#[DataProvider('formatHoldTypeProvider')]
	public function testHoldTypeResolvedFromFormatMap(?string $formatHoldType, int $treatBibOrItemHoldsAs, string $expectedHoldType): void {
		$this->setupHoldTypeConfiguration($formatHoldType, $treatBibOrItemHoldsAs);
		$this->injectRecordDriver();

		$this->assertEquals($expectedHoldType, $this->getHyperholdRecordHoldType(self::RECORD_ID));
	}

	public function testInvalidRecordIsNotBibHold(): void {
		$this->setupHoldTypeConfiguration('bib');
		$this->injectRecordDriver(false);

		$this->assertEquals('none', $this->getHyperholdRecordHoldType(self::RECORD_ID));
	}

	public function testVolumesTreatedAsItemHoldsRequireItemHold(): void {
		$this->setupHoldTypeConfiguration('bib');
		$this->injectRecordDriver(true, true, true);

		$this->assertEquals('item', $this->getHyperholdRecordHoldType(self::RECORD_ID));
	}

	public function testVolumesNotTreatedAsItemHoldsStayBibHold(): void {
		$this->setupHoldTypeConfiguration('bib');
		$this->injectRecordDriver(true, true, false);

		$this->assertEquals('bib', $this->getHyperholdRecordHoldType(self::RECORD_ID));
	}

	public function testSubmitHyperholdRequiresLogin(): void {
		UserAccount::$isLoggedIn = false;
		$_REQUEST = [
			'groupedWorkId' => 'phpunit-grouped-work',
			'records' => json_encode([self::RECORD_ID]),
		];

		$result = (new Record_AJAX())->submitHyperhold();

		$this->assertFalse($result['success']);
		$this->assertEquals('Please log in to place holds', $result['message']);
	}

	public function testSubmitHyperholdRequiresRecords(): void {
		$this->loginUser($this->createStub(User::class));
		$_REQUEST = [
			'groupedWorkId' => 'phpunit-grouped-work',
			'records' => json_encode([]),
		];

		$result = (new Record_AJAX())->submitHyperhold();

		$this->assertFalse($result['success']);
		$this->assertEquals('No records selected for Hyperhold', $result['message']);
	}

	public static function refusedHoldTypeProvider(): array {
		return [
			'item format' => ['item', 1],
			'either format treated as item' => ['either', 3],
			'none format' => ['none', 1],
		];
	}

	#[DataProvider('refusedHoldTypeProvider')]
	public function testSubmitHyperholdRefusesRecordsThatAreNotBibHolds(string $formatHoldType, int $treatBibOrItemHoldsAs): void {
		$this->setupHoldTypeConfiguration($formatHoldType, $treatBibOrItemHoldsAs);
		$this->injectRecordDriver();

		//No holds should reach the ILS when a selected record needs an item level hold
		$user = $this->createMock(User::class);
		$user->method('getPickupLocationCode')->willReturn('main');
		$user->expects($this->never())->method('getCatalogDriver');
		$this->loginUser($user);

		$_REQUEST = [
			'groupedWorkId' => 'phpunit-grouped-work',
			'records' => json_encode([self::RECORD_ID]),
			'pickupBranch' => 'main',
		];

		$result = (new Record_AJAX())->submitHyperhold();

		$this->assertFalse($result['success']);
		$this->assertEquals('Unable to place hold', $result['title']);
		$this->assertEquals('One or more of the selected editions requires selecting a specific item. Please place holds on those editions individually.', $result['message']);
	}

	public function testSubmitHyperholdPlacesBibHolds(): void {
		$this->setupHoldTypeConfiguration('bib');
		$this->injectRecordDriver();

		$catalogDriver = $this->createMock(CatalogConnection::class);
		$catalogDriver->expects($this->once())
			->method('placeHold')
			->with($this->anything(), self::RECORD_ID, 'main', null)
			->willReturn(['success' => true]);

		$user = $this->createStub(User::class);
		$user->method('getCatalogDriver')->willReturn($catalogDriver);
		$this->loginUser($user);

		$_REQUEST = [
			'groupedWorkId' => 'phpunit-grouped-work',
			'records' => json_encode([self::RECORD_ID]),
			'pickupBranch' => 'main',
		];

		$result = (new Record_AJAX())->submitHyperhold();

		$this->assertTrue($result['success']);
	}
}
