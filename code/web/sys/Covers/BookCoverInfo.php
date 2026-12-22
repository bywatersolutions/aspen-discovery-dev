<?php /** @noinspection PhpMissingFieldTypeInspection */


class BookCoverInfo extends DataObject {
	public $__table = 'bookcover_info';    // table name
	protected $id;
	protected $recordType;
	protected $recordId;
	protected $firstLoaded;
	/** @noinspection PhpUnused */
	protected $lastUsed;
	protected $imageSource;
	protected $sourceWidth;
	protected $sourceHeight;
	protected $thumbnailLoaded;
	protected $mediumLoaded;
	protected $largeLoaded;
	protected $uploadedImage;
	protected $disallowThirdPartyCover;
	protected $original_url;
	protected $original_url_small;
	protected $original_url_medium;
	protected $original_url_large;
	protected $last_url_validation;
	/** Timestamp of the last time the cover was invalidated; added to cover URLs so caches never serve an old image. */
	protected $coverVersion;

	public function getNumericColumnNames(): array {
		return [
			'id',
			'sourceWidth',
			'sourceHeight',
			'thumbnailLoaded',
			'mediumLoaded',
			'largeLoaded',
			'uploadedImage',
			'disallowThirdPartyCover',
			'last_url_validation',
			'coverVersion',
		];
	}

	/** Cover version expression for bulk SQL invalidations; always moves forward, even twice in one second. */
	private const NEXT_COVER_VERSION_SQL = 'GREATEST(UNIX_TIMESTAMP(), coverVersion + 1)';

	public function getCoverVersion() : int {
		return (int)$this->coverVersion;
	}

	public function insert(string $context = '') : int|bool {
		if (empty($this->coverVersion)) {
			$this->__set('coverVersion', time());
		}
		return parent::insert($context);
	}

	/**
	 * Bump the cover version whenever a size is marked as not loaded: that is how a reload, upload, theme change or
	 * third party cover change invalidates a cover. Marking a size loaded again (the image being regenerated)
	 * does not bump it, so one invalidation means one new URL.
	 */
	public function update(string $context = '') : int|bool {
		foreach (['thumbnailLoaded', 'mediumLoaded', 'largeLoaded'] as $loadedField) {
			if (in_array($loadedField, $this->_changedFields) && empty($this->$loadedField)) {
				$this->__set('coverVersion', max(time(), (int)$this->coverVersion + 1));
				break;
			}
		}
		return parent::update($context);
	}

	private static $_allCoversReloadedThisSession = false;

	/**
	 * Reloads all default covers, will only reload them once per session to improve performance when updating all themes etc.
	 * @return void
	 */
	public function reloadAllDefaultCovers() : void {
		if (!self::$_allCoversReloadedThisSession) {
			$this->query("UPDATE " . $this->__table . " SET thumbnailLoaded = 0, mediumLoaded = 0, largeLoaded = 0, coverVersion = " . self::NEXT_COVER_VERSION_SQL . " where imageSource = 'default'");
			self::$_allCoversReloadedThisSession = true;
		}
	}

	public function reloadOMDBCovers() : void {
		$this->query("UPDATE " . $this->__table . " SET thumbnailLoaded = 0, mediumLoaded = 0, largeLoaded = 0, coverVersion = " . self::NEXT_COVER_VERSION_SQL . " where imageSource = 'omdb_title' OR imageSource = 'omdb_title_year'");
	}

	public function getImageSource() : ?string {
		return $this->imageSource;
	}

	public function getDisallowThirdPartyCover() {
		return $this->disallowThirdPartyCover;
	}

	/**
	 * @return mixed
	 */
	public function getRecordId() : string {
		return $this->recordId;
	}

	/**
	 * @return string
	 */
	public function getRecordType() : string {
		return $this->recordType;
	}

	/**
	 * @param string $recordType
	 */
	public function setRecordType(string $recordType): void {
		$this->__set('recordType', $recordType);
	}

	public function setRecordId(string $recordId): void {
		$this->__set('recordId', $recordId);
	}

	public function setImageSource(string $imageSource): void {
		if ($this->imageSource !== $imageSource) {
			$this->clearOriginalUrls();
			$this->setLastUrlValidation(0);
		}
		$this->__set('imageSource', $imageSource);
	}

	/**
	 * Get the original URL of the cover image
	 * @return string|null
	 */
	//TODO: Keep original_url as a legacy fallback for one release, then remove the fallback and drop the column
	public function getOriginalUrl(string $size): ?string
	{
		$sizeProperty = $this->getOriginalUrlPropertyForSize($size);
		$storedUrl = ($sizeProperty !== null && !empty($this->$sizeProperty)) ? $this->$sizeProperty : $this->original_url;
		if (empty($storedUrl) || substr($storedUrl, 0, 32) !== $this->getValidationHash()) {
			return null;
		}
		$url = substr($storedUrl, 32);
		return $url == '' ? null : $url;
	}

	/**
	 * Set the original URL of the cover image
	 * @param string $url
	 * @param string $size
	 */
	public function setOriginalUrl(string $url, string $size): void {
		$url = $this->getValidationHash() . $url;
		$this->__set($this->getOriginalUrlPropertyForSize($size) ?? 'original_url', $url);
	}

	public function getValidationHash(): string {
		return md5(implode('|', [
			$this->getImageSource(),
			$this->getSourceWidth(),
			$this->getSourceHeight(),
			$this->getUploadedImage(),
			// A new row holds null here until it is reloaded from the database (default 0), which made the
			// hash stored on first lookup never match on later requests. Cast so both give the same hash.
			(int)$this->getDisallowThirdPartyCover(),
		]));
	}

	public function clearOriginalUrls(): void {
		$this->__set('original_url', '');
		$this->__set('original_url_small', '');
		$this->__set('original_url_medium', '');
		$this->__set('original_url_large', '');
	}

	/**
	 * Get the timestamp when the URL was last validated
	 * @return int|null
	 */
	public function getLastUrlValidation(): ?int
	{
		return $this->last_url_validation;
	}

	/**
	 * Set the timestamp when the URL was last validated
	 * @param ?int $timestamp
	 */
	public function setLastUrlValidation(?int $timestamp): void {
		$this->__set('last_url_validation', $timestamp);
	}

	public function setThumbnailLoaded(int $loaded) : void {
		$this->__set('thumbnailLoaded', $loaded);
	}

	public function setMediumLoaded(int $loaded) : void {
		$this->__set('mediumLoaded', $loaded);
	}

	public function setLargeLoaded(int $loaded) : void {
		$this->__set('largeLoaded', $loaded);
	}

	public function isThumbnailLoaded() : bool {
		return $this->thumbnailLoaded;
	}

	public function isMediumLoaded() : bool {
		return $this->mediumLoaded;
	}

	public function isLargeLoaded() : bool {
		return $this->largeLoaded;
	}

	public function setLastUsed(int $lastUsed): void {
		$this->__set('lastUsed', $lastUsed);
	}

	public function getSourceWidth() : ?int {
		return $this->sourceWidth;
	}

	public function setSourceWidth(int $sourceWidth): void {
		$this->__set('sourceWidth', $sourceWidth);
	}

	public function getSourceHeight() : ?int {
		return $this->sourceHeight;
	}

	public function setSourceHeight(int $sourceHeight): void {
		$this->__set('sourceHeight', $sourceHeight);
	}

	public function getUploadedImage() : ?bool {
		return $this->uploadedImage;
	}

	public function setUploadedImage(bool $uploadedImage): void {
		$this->__set('uploadedImage', $uploadedImage);
	}

	/** @noinspection PhpUnused */
	public function getFirstLoaded() : ?int {
		return $this->firstLoaded;
	}

	public function setFirstLoaded(int $firstLoaded): void {
		$this->__set('firstLoaded', $firstLoaded);
	}

	private function getOriginalUrlPropertyForSize(string $size): ?string {
		return match ($size) {
			'small' => 'original_url_small',
			'medium' => 'original_url_medium',
			'large' => 'original_url_large',
			default => null,
		};
	}

	/** Sources that are always served from local disk by bookcover.php, never redirected. */
	public const LOCALLY_CACHED_SOURCES = ['default', 'upload', 'loral'];

	/**
	 * How long after the last successful validation an original URL may be put directly into a page.
	 * After this, the page links to bookcover.php again so the URL is revalidated there.
	 */
	public const INLINE_URL_MAX_AGE = 14 * 86400;

	/** @var array<string, BookCoverInfo|null> Covers loaded by preloadCovers, keyed by "recordType:recordId". */
	private static array $preloadedCovers = [];

	/**
	 * Load the cover information for a set of records with a single query so that pages can link
	 * directly to validated original cover URLs rather than sending one bookcover.php request per record,
	 * and can add each cover's version to the bookcover.php URLs it still uses.
	 *
	 * @param string $recordType The bookcover_info recordType, e.g. grouped_work.
	 * @param string[] $recordIds
	 */
	public static function preloadCovers(string $recordType, array $recordIds): void {
		$idsToLoad = [];
		foreach ($recordIds as $recordId) {
			$key = "$recordType:$recordId";
			if (!array_key_exists($key, self::$preloadedCovers)) {
				// Mark as loaded so records without a row are not queried again.
				self::$preloadedCovers[$key] = null;
				$idsToLoad[] = $recordId;
			}
		}
		if (empty($idsToLoad)) {
			return;
		}
		$bookCoverInfo = new BookCoverInfo();
		$bookCoverInfo->setRecordType($recordType);
		$bookCoverInfo->whereAddIn('recordId', $idsToLoad, true);
		$bookCoverInfo->find();
		while ($bookCoverInfo->fetch()) {
			self::$preloadedCovers["$recordType:" . $bookCoverInfo->getRecordId()] = clone $bookCoverInfo;
		}
	}

	/**
	 * Get a validated original cover URL for a record loaded by preloadCovers, or null if the page should
	 * link to bookcover.php (not preloaded, no stored URL, stale validation, local or referenced cover).
	 */
	public static function getPreloadedOriginalUrl(string $recordType, string $recordId, string $size): ?string {
		$bookCoverInfo = self::$preloadedCovers["$recordType:$recordId"] ?? null;
		if ($bookCoverInfo === null) {
			return null;
		}
		require_once ROOT_DIR . '/sys/SystemVariables.php';
		$systemVariables = SystemVariables::getSystemVariables();
		if (!$systemVariables || !$systemVariables->useOriginalCoverUrls) {
			return null;
		}
		$imageSource = $bookCoverInfo->getImageSource() ?? '';
		if ($imageSource === '' || str_starts_with($imageSource, 'reference') || in_array($imageSource, self::LOCALLY_CACHED_SOURCES, true)) {
			return null;
		}
		$lastValidation = $bookCoverInfo->getLastUrlValidation();
		if (empty($lastValidation) || time() - $lastValidation > self::INLINE_URL_MAX_AGE) {
			return null;
		}
		$url = $bookCoverInfo->getOriginalUrl($size);
		// Only https (no mixed content) and nothing that needs escaping in an attribute or already has a fragment.
		if ($url === null || !preg_match('~^https://[^\s"\'<>#]+$~i', $url)) {
			return null;
		}
		return $url;
	}

	/**
	 * Get the cover version of a record loaded by preloadCovers to add to its bookcover.php URL, or null if the
	 * record was not preloaded or has no version yet (its first lookup has not happened).
	 */
	public static function getPreloadedCoverVersion(string $recordType, string $recordId): ?int {
		$bookCoverInfo = self::$preloadedCovers["$recordType:$recordId"] ?? null;
		if ($bookCoverInfo === null || $bookCoverInfo->getCoverVersion() <= 0) {
			return null;
		}
		return $bookCoverInfo->getCoverVersion();
	}
}
