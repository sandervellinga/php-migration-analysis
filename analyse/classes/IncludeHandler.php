<?php 

require_once 'GraphHandler.php';

class IncludeHandler
{
	private $files;
	private $includes;
	private $includeKeys;
	
	/**
	 * Constuctor
	 */
	public function __construct()
	{

		$this->setFileAndIncludeData();
		$this->includeKeys = $this->getIncludeKeysFromStrings();
	}
	
	// Getters and setters

	/**
	 * getIncludes
	 * 
	 */
	private function getIncludeKeys()
	{
		return $this->includeKeys;
	}
	
	// Functions
	
	/**
	 * getTransitiveIncludes
	 * 
	 */
	private function getTransitiveIncludes()
	{
		return $this->transitiveIncludes;
	}
	
	/**
	 * setFileAndIncludeData
	 * 
	 * Retrieves the file and include data from the database
	 */
	private function setFileAndIncludeData()
	{
		$result = execute_query("select * from files");
		$files = array();
		while ($row = mysql_fetch_assoc($result)) {
			$files[$row['id']] = $row['file_name'];
		}
		$this->files = $files;
		
		$result = execute_query("select * from includes");
		$includes = array();
		while ($row = mysql_fetch_assoc($result)) {
			$includes[$row['file_id']][] = $row['file_name'];
		}
		$this->includes = $includes;
	}
	
	/**
	 * calculateAndSaveTransitiveIncludes
	 * 
	 * Calculates the transitive include graph and saves it to the database
	 * This function will only execute when the transitive include graph hasn't
	 * been calculated before
	 */
	public function calculateAndSaveTransitiveIncludes()
	{
		$includeTransitiveResult = execute_query('SELECT * FROM include_transitive;');
		$includeTransitiveCount = mysql_num_rows($includeTransitiveResult);	
		
		// if the transitive include graph is already calculated, do nothing
		if ($includeTransitiveCount == 0) {
			$graphHandler = new GraphHandler($this->getIncludeKeys());
			$transitiveIncludes = $graphHandler->getTransitiveGraph();

			foreach ($transitiveIncludes as $fileid => $includes) {
				if (count($includes) > 0) {
					foreach ($includes as $includeid => $dummy) {
						execute_query("INSERT INTO include_transitive (file_id, included_file_id) VALUES ({$fileid}, {$includeid});");
					}
				}
			}
		} else {
			return false;
		}
	}
	
	/**
	 * getIncludeKeysFromStrings
	 * 
	 * Transforms the string includes to file keys
	 */
	private function getIncludeKeysFromStrings()
	{
		$includeKeys = array();

		foreach ($this->includes as $fileid => $fileIncludes) {
			foreach ($fileIncludes as $file) {
				if (key_exists($fileid, $includeKeys)) {
					$includeKeys[$fileid] = $includeKeys[$fileid] + $this->getPossibleFileIds($file);
				} else {
					$keys = $this->getPossibleFileIds($file);
					if (count($keys) > 0) {
						$includeKeys[$fileid] = $keys;
					}
				}
			} 
		}
		
		return $includeKeys;
	}
	
	/**
	 * getPossibleFileIds
	 * 
	 * Gets the possible file ids of some include string
	 * 
	 * Often the string is a substring of some filename, 
	 * this can result in finding multiple hits on one 
	 * include string (when the substring occurs more than
	 * once)
	 */
	private function getPossibleFileIds($include)
	{
		$ids = array();
		
		// If we are looking for a file without a given path add a slash ('/'). When we are looking for 'a.php' this 
		// prevents including files which only end on the file we are looking for. for example: '/somepath/filea.php' 
		// would be included but by looking for '/a.php' this is not possible. Also remove reference to '../' and 
		// inserts a '/' before a folder if not present.
		$include = str_replace('../', '', $include);
		if (substr($include, 0, 1) != '/') {
			$include = '/' . $include;
		}
		
		foreach ($this->files as $key => $file) {
			if (strpos($file, $include) !== false) {
				$ids[$key] = '';
			}
		}

		return $ids;
	}
	
	/**
	 * execute_query
	 * 
	 * Executes a mysql query and takes care of the error handling
	 */
	private function execute_query($query)
	{
		$result = mysql_query($query);
		if (!$result) {
		    $message  = 'Invalid query: ' . mysql_error() . "\n";
		    $message .= 'Whole query: ' . $query;
		    die($message);
		}
		
		return $result;
	}
}
?>