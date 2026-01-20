<?php 

require_once 'GraphHandler.php';

class FunctionCallHandler
{
	private $files = array();
	private $includes = array();
	private $aliasTypes = array();
	
	public function __construct()
	{
		$this->setDatabaseData();
	}
	
	/**
	 * setAliasTypes
	 * 
	 * Setter for alias types - we use this method to recalculate the function calls
	 * 
	 * @param stringp[] $aliasTypes
	 */
	public function setAliasTypes($aliasTypes)
	{
		$this->aliasTypes = $aliasTypes;
	}
	
	/**
	 * setDatabaseData
	 * 
	 * Retrieves the file and include data from the database
	 */
	private function setDatabaseData()
	{
		$result = execute_query("select * from files");
		$files = array();
		while ($row = mysql_fetch_assoc($result)) {
			$files[$row['id']] = $row['file_name'];
		}
		$this->files = $files;
		
		$result = execute_query("select * from include_transitive");
		$includes = array();
		while ($row = mysql_fetch_assoc($result)) {
			$includes[$row['file_id']][] = $row['included_file_id'];
		}
		
		$this->includes = $includes;
		
		$result = execute_query("select * from alias_types");
		$aliasTypes = array();
		while ($row = mysql_fetch_assoc($result)) {
			$aliasTypes[$row['variable_name']][$row['variable_type']] = '';
		}
		
		$this->aliasTypes = $aliasTypes;
	}
	
	/**
	 * calculateAndSaveLocalTransitiveFunctionCalls
	 * 
	 * Calculates the transitve function calls inside a class,
	 * only calls on 'this' are considered
	 */
	public function calculateAndSaveLocalTransitiveFunctionCalls()
	{
		// Clean the database table so we don't have duplicates
		mysql_query("TRUNCATE TABLE function_call_transitive_local");
	
		// Only get the local calls
		$localCallsOnly = true;
		$functionCallsWithIds = $this->getFunctionCallsAsKeys($localCallsOnly);

		foreach ($functionCallsWithIds as $callerId => $calls) {
			foreach ($calls as $callId => $possibleFunctionIds) {
				foreach ($possibleFunctionIds as $possibleFunctionId) {
					$functionCalls[$callerId][$possibleFunctionId] = '';
				}
			}
		}
		
		// Make the graph transitive
		$graphHandler = new GraphHandler($functionCalls);
		$transitiveFunctionCalls = $graphHandler->getTransitiveGraph();

		foreach ($transitiveFunctionCalls as $callerId => $calls) {
			if (count($calls) > 0) {
				foreach ($calls as $calleeId => $dummy) {
					execute_query("INSERT INTO function_call_transitive_local (caller_id, callee_id) VALUES ({$callerId}, {$calleeId});");
				}
			}
		}
	}
	
	/**
	 * calculateAndSaveTransitiveFunctionCalls
	 * 
	 * Saves the transitive call graph into database
	 * 
	 * @param integer[] $functionCalls
	 */
	public function calculateAndSaveTransitiveFunctionCalls()
	{
		mysql_query("TRUNCATE TABLE function_call_transitive");
	
		$result = execute_query("select * from function_calls_as_keys");
		$files = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionCalls[$row['caller_id']][$row['callee_id']] = '';
		}

		$graphHandler = new GraphHandler($functionCalls);
		$transitiveFunctionCalls = $graphHandler->getTransitiveGraph();
		
		foreach ($transitiveFunctionCalls as $callerId => $calls) {
			if (count($calls) > 0) {
				foreach ($calls as $calleeId => $dummy) {
					execute_query("INSERT INTO function_call_transitive (caller_id, callee_id) VALUES ({$callerId}, {$calleeId});");
				}
			}
		}
		
	}
	
	/**
	 * calculateAndSaveFunctionCallsAsKeys
	 * 
	 * Transforms the function call strings to function ids
	 */
	public function calculateAndSaveFunctionCallsAsKeys()
	{
		// Clean the database table because we have new alias information
		mysql_query("TRUNCATE TABLE function_calls_as_keys");
	
		$functionCallsWithIds = $this->getFunctionCallsAsKeys();
		
		foreach ($functionCallsWithIds as $callerId => $calls) {
			foreach ($calls as $callId => $possibleFunctionIds) {
				foreach ($possibleFunctionIds as $possibleFunctionId) {
					execute_query("INSERT INTO function_calls_as_keys (call_id, caller_id, callee_id) VALUES ({$callId}, {$callerId}, {$possibleFunctionId});");
				}
			}
		}
		
		return $functionCallsWithIds;
	}
	
	/**
	 * getFileFunctionCalls
	 * 
	 * Gets all the function calls for some file
	 * 
	 * @param integer $fileId
	 */
	private function getFunctionCallsForFileId($fileId, $localCallsOnly)
	{
		$query = "	select 
					function_calls.id as call_id,
					function_calls.caller_id,
					function_calls.callee_name,
					function_calls.full_callee_name,
					function_calls.invocated_variable,
					functions.file_id
					from function_calls 
					LEFT JOIN functions ON function_calls.caller_id = functions.id 
					WHERE functions.file_id = {$fileId}";
		
		if ($localCallsOnly) {
			$query .= " and function_calls.invocated_variable = 'this'";
		}
		
		$result = execute_query($query);
		$functionCalls = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionCalls[$row['caller_id']][] = array('call_id' => $row['call_id'], 'function_name' => $row['callee_name'], 'full_function_name' => $row['full_callee_name'], 'invocated_variable' => $row['invocated_variable']);
		}
		
		return $functionCalls;
	}
	
	/**
	 * getFunctionCallsAsKeys
	 * 
	 * Transforms the string function calls to function ids
	 * 
	 * If the $localCallsOnly parameter is set, only function calls that are method invocations
	 * on their themself are considered
	 */
	private function getFunctionCallsAsKeys($localCallsOnly = false)
	{
		$functionCallsWithIds = array();
		$aliasTypes = $this->aliasTypes;
		if (count($aliasTypes) > 0) {
			$aliasTypeChecking = true;
		} else {
			$aliasTypeChecking = false;
		}
		
		foreach ($this->files as $fileId => $fileName) {
			$functionCalls = $this->getFunctionCallsForFileId($fileId, $localCallsOnly);

			// the calls in a function
			foreach ($functionCalls as $callerId => $calls) {
				if (count($calls > 0)) {
					$callsWithIds = array();

					// single function calls
					foreach ($calls as $calleeData) {
						$variableTypes = array();
						if ($aliasTypeChecking && isset($calleeData['invocated_variable']) && isset($aliasTypes[$calleeData['invocated_variable']])) {
							$variableTypes = $aliasTypes[$calleeData['invocated_variable']];
							// when a variable has phpMethodInvocation as assignment, this means it somewhere refers to an unknown type
							// because there is a type we don't know about we have to take all classes with with the function
							// we're looking for (or we could end up not finding the funtion when its declared in the unknown type class)
							if (key_exists('phpMethodInvocation', $variableTypes)) {
								$variableTypes = array();
							}
						}
						
						$possibleFunctionIds = $this->getPossibleFunctionIds($fileId, $calleeData['function_name'], $calleeData['full_function_name'], array_keys($variableTypes));
						if (count($possibleFunctionIds) > 0) {
							$callsWithIds[$calleeData['call_id']] = $possibleFunctionIds;
						} 
					}
				}
				if (!empty($callsWithIds)) {
					$functionCallsWithIds[$callerId] = $callsWithIds;
				}
			}
		}
		
		return $functionCallsWithIds;
	}
	
	/**
	 * getPossibleFunctionIds
	 * 
	 * * Gets the possible function ids of some function name
	 * 
	 * @param integer $fileId
	 * @param string $functionName
	 * @param string[] $variableTypes
	 */
	private function getPossibleFunctionIds($fileId, $functionName, $fullFunctionName, $variableTypes)
	{
		if ($fullFunctionName) {
			$query = "select id from functions where function_name = \"{$functionName}\"";
		} else {
			$useIncludes = true;
			if ($useIncludes && !empty($this->includes[$fileId])) {
				$includeIds = $this->includes[$fileId];	
				$whereQuery = "file_id in ({$fileId}";
			
				foreach ($includeIds as $id) {
					$whereQuery .= ", {$id}";
				}
				$whereQuery .= ')';
			} elseif ($useIncludes) {
				$whereQuery .= "file_id = {$fileId}";
			} else {
				$whereQuery .= "true";
			}

			$variableTypesCount = count($variableTypes);
			if ($variableTypesCount > 0) {
				$query = "select id from functions where {$whereQuery} and (";
				
				for ($i = 0; $i < $variableTypesCount; $i++) {
					$type = $variableTypes[$i];
					
					if (($variableTypesCount - $i) > 1) {
						$query .= "function_name like \"%:{$type}+{$functionName}\" or ";
					} else {
						$query .= "function_name like \"%:{$type}+{$functionName}\"";
					}
				}
				$query .= ')';
	
			} else {
				$query = "select id from functions where {$whereQuery} and function_name like \"%+{$functionName}\"";
			}
		}
		
		$result = execute_query($query);
		$ids = array();
		while ($row = mysql_fetch_assoc($result)) {
			$ids[] = $row['id'];
		}
		
		return $ids;
	}
}

?>