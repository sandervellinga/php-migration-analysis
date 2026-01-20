<?php

class PHPAnalyser
{
	private $funtions = array();
	private $functionCallArguments = array();
	
	function __construct() 
	{
		$this->setDatabaseData();
	}
	
	/**
	 * calculateAndSaveMultipleUsedVariables
	 * 
	 * Finds and saves the variables that are used more than once as a
	 * argument in a function call
	 */
	public function calculateAndSaveMultipleUsedVariables()
	{
		$multipleUsedVariables = $this->locateMultipleUsedVariables();
		
		$modifiedVariables = $this->locateModifiedVariables($multipleUsedVariables);
		
		return $modifiedVariables;
	}
	
	/**
	 * setDatabaseData
	 * 
	 * Retrieves needed data from the database
	 */
	private function setDatabaseData()
	{
		$result = execute_query("select * from functions");
		$functions = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functions[] = $row['id'];
		}
		$this->functions = $functions;
	}
	
	/**
	 * locateModifiedVariables
	 * 
	 * Loop through the multiple used variable list and searches if previously used
	 * variable gets modified
	 * 
	 * @param mixed[] $multipleUsedVariables
	 */
	private function locateModifiedVariables($multipleUsedVariables)
	{
		$modifiedVariables = array();
		foreach ($multipleUsedVariables as $function => $functionCalls) {
			foreach ($functionCalls as $callId => $arguments) {
				foreach ($arguments as $argument => $previouslyUsedVariables) {
					// How the current argument was used before (what variable name) and what call ids
					foreach ($previouslyUsedVariables as $variableName => $previouslyCalls) {
						foreach ($previouslyCalls as $previousCallId => $callData) {
							// To what functions can the call refer
							$functionIds = $this->getPossibleFunctionIdsForCallId($previousCallId);
							
							// If the call is a method invocation we need to see if the called method modifies itself (this)
							// or if the method calls any other methods of the same class that modifies the object
							$methodInvocation = $callData['invocation'];
							if ($methodInvocation) {
								if ($argument != $variableName) {
									/* 	Check if the variable that is used can exist at the location of the call
										for example:
										1. $someVar = new SomeVar();
										2. $someVar->setPropery('somethingNew');
										3. $newVar = $someVar;
										4. echo $newVar->getPropery();
										
										newVar is an alias for someVar but is declared after the modifications on someVar so this program has the 
										same output in php4 and php5. However if we place line 3 before line 2, the statement on line 4 outputs a 
										different result in php5 compared to php4. Therefore we need to know if newVar could* be an alias for someVar 
										at the call site (line 2) if it doesn't, calling setProperty() on someVar shouldn't influence newVar.
										
										*we say 'could be' because the declaration of newVar could be condition based, but we don't check for conditions 
									*/ 
									$callLocation = $callData['statement_number'];
									$variableExistAtCall = $this->variableExistAtCall($argument, $variableName, $callLocation);

									if ($variableExistAtCall) {
										$modifyingFunctions = $this->checkWhatFunctionsModifiesThemself($functionIds);
										if (count($modifyingFunctions) > 0) {
											$functionDefinition = $this->getCallLocation($callId);
											$callAsString = $this->getCallAsString($callId);
											$previousCallAsString = $this->getCallAsString($previousCallId);
											
											$spot = array(
												'type' 					=> 1, // METHOD INVOCATION
												'location' 				=> $functionDefinition,
												'reuse_call' 			=> $callAsString,
												'reuse_call_id' 		=> $callId,
												'reuse_variable' 		=> $argument,
												'original_call' 		=> $previousCallAsString,
												'original_call_id' 		=> $previousCallId,
												'original_variable'		=> $variableName,
												'modifying_functions' 	=> $modifyingFunctions
											);
										
											$modifiedVariables[] = $spot;	
										}
									}
								}
							} else {
								$accesibleFunctions = $this->getAccessibleFunctions($functionIds);
								$variableAliases = $this->getVariableOccurences($variableName);
								
								// Check if there are functions which modify an alias of the variable directly
								$modifyingFunctionsDirect = $this->transitiveFunctionModifiesVariableDirectly($function, $accesibleFunctions, $variableAliases);
								if (count($modifyingFunctionsDirect) > 0) {										
									$functionDefinition = $this->getCallLocation($callId);
									$callAsString = $this->getCallAsString($callId);
									$previousCallAsString = $this->getCallAsString($previousCallId);
									
									$spot = array(
										'type' 					=> 2, // FUNCTION CALL WHICH DIRECTLY MODIFIES AN OBJECT
										'location' 				=> $functionDefinition,
										'reuse_call' 			=> $callAsString,
										'reuse_call_id' 		=> $callId,
										'reuse_variable' 		=> $argument,
										'original_call' 		=> $previousCallAsString,
										'original_call_id' 		=> $previousCallId,
										'original_variable'		=> $variableName,
										'modifying_functions' 	=> $modifyingFunctionsDirect
									);
								
									$modifiedVariables[] = $spot;
								}
								
								// Check if there are functions which modify an alias of the variable indirectly with a setter
								$modifyingFunctionsIndirect = $this->transitiveFunctionModifiesVariableIndirectly($function, $accesibleFunctions, $variableAliases);
								if (count($modifyingFunctionsIndirect) > 0) {
									$functionDefinition = $this->getCallLocation($callId);
									$callAsString = $this->getCallAsString($callId);
									$previousCallAsString = $this->getCallAsString($previousCallId);
								
									$spot = array(
										'type' 					=> 3, // FUNCTION CALL WHICH MODIFIED OBJECT THROUGH SETTER
										'location' 				=> $functionDefinition,
										'reuse_call' 			=> $callAsString,
										'reuse_call_id' 		=> $callId,
										'reuse_variable' 		=> $argument,
										'original_call' 		=> $previousCallAsString,
										'original_call_id' 		=> $previousCallId,
										'original_variable'		=> $variableName,
										'modifying_functions' 	=> $modifyingFunctionsIndirect
									);
								
									$modifiedVariables[] = $spot;	
								}
							}
						}
					}
				}
			}
		}

		return $modifiedVariables;
	}

	/**
	 * getFunctionNameById
	 * 
	 * Returns the function name given the function id
	 * 
	 * @param integer $functionId
	 * @return string
	 */
	private function getFunctionNameById($functionId)
	{
		$query = "
			select function_name 
			from functions
			where id = {$functionId}";

		$result = execute_query($query);
		while ($row = mysql_fetch_assoc($result)) {
			 $functionName = $row['function_name'];
		}
		
		return $functionName;
	}
	
	/**
	 * getCallLocation
	 * 
	 * Returns the function name where a function call is made
	 * 
	 * @param integer $callId
	 * @return string
	 */
	private function getCallLocation($callId)
	{
		$query = "
			select functions.function_name 
			from function_calls
			left join functions on function_calls.caller_id = functions.id
			where function_calls.id = {$callId}";

		$result = execute_query($query);
		while ($row = mysql_fetch_assoc($result)) {
			 $functionName = $row['function_name'];
		}
		
		return $functionName;
	}

	/**
	 * getCallAsString
	 * 
	 * Returns the callee name
	 * 
	 * @param integer $callId
	 * @return string
	 */
	private function getCallAsString($callId)
	{
		$query = "
			select callee_name
			from function_calls
			where function_calls.id = {$callId}";

		$result = execute_query($query);
		while ($row = mysql_fetch_assoc($result)) {
			 $callName = $row['callee_name'];
		}
		
		return $callName;
	}
	
	/**
	 * transitiveFunctionModifiesVariableIndirectly
	 * 
	 * Finds functions which indirectly* modify an alias of some object
	 * *indirectly means using a setter
	 * 
	 * @param integer[] $accesibleFunctions
	 * @param string[] $variableAliases
	 * @return mixed[] $modifyingFunctions
	 */
	private function transitiveFunctionModifiesVariableIndirectly($functionId, $accesibleFunctions, $variableAliases)
	{
		$modifyingFunctions = array();
		
		if (count($accesibleFunctions) > 0 && count($variableAliases) > 0) {
			$functionString = $this->buildSQLInStatementString($accesibleFunctions);
			$aliasString = $this->buildSQLInStatementString($variableAliases);
	
			$query = "
				select function_calls_as_keys.call_id, function_calls.callee_name as callstring, function_calls_as_keys.caller_id, function_calls_as_keys.callee_id, callertable.function_name as caller_name, calleetable.function_name as callee_name, function_calls.invocated_variable
				from function_calls_as_keys
				left join function_calls on function_calls_as_keys.call_id = function_calls.id
				left join functions as callertable on function_calls_as_keys.caller_id = callertable.id
				left join functions as calleetable on function_calls_as_keys.callee_id = calleetable.id
				where 
					function_calls.caller_id in ({$functionString}) 
				and
					function_calls.invocated_variable in ({$aliasString})
			";
			
			$result = execute_query($query);
			$invocatingFunctions = array();
			while ($row = mysql_fetch_assoc($result)) {
				$invocatingFunctions[$row['caller_id']]['name'] = $row['caller_name'];
				$invocatingFunctions[$row['caller_id']]['invocations'][$row['call_id']]['invocated_variable'] = $row['invocated_variable'];
				$invocatingFunctions[$row['caller_id']]['invocations'][$row['call_id']]['name'] = $row['callstring'];
				
				$invocatingFunctions[$row['caller_id']]['invocations'][$row['call_id']]['possible_methods'][] = array(
																				'callee_id' => $row['callee_id'],
																				'callee_name' => $row['callee_name']
																				);
			}
			
			/**
			 * Each function represents a method of some class, therefore you want to check if the 
			 * method modifies itself. But the method could also call other local functions which
			 * could modify the itself therefore the local reachable functions from that method 
			 * also need to be considered.
			 * 
			 * $object->doSomething();
			 * 
			 * private function doSomething() {
			 *    $this->CallOtherPrivateModifyingMethod(); // this method could also modify the object
			 * }
			 * 
			 */
			foreach($invocatingFunctions as $startFunctionId => $functionData) {
				foreach($functionData['invocations'] as $call_id => $methodInvocationData) {
					foreach($methodInvocationData['possible_methods'] as $method) {
						
						
						$modifyingMethods = array();
						$localFunctions = $this->getAccessibleFunctions($method['callee_id'], true);
						$localFunctions[] = $method['callee_id']; 
						$localFunctionString = $this->buildSQLInStatementString($localFunctions);
	
						$query = "
							select modified_variables.function_id, functions.function_name, modified_variables.variable_name, modified_variables.property
							from modified_variables
							left join functions on modified_variables.function_id = functions.id
							where 
								function_id in ({$localFunctionString})
							and 
								function_id != {$functionId}
							and
								variable_name = 'this'
						";
				
						$modifyingMethods = array();
						$result = execute_query($query);
						while ($row = mysql_fetch_assoc($result)) {
							$invocatedMethodId = $row['function_id'];
							$modifyingMethods[$invocatedMethodId]['function'] = $row['function_name'];
							$modifyingMethods[$invocatedMethodId]['modified_variables'][] = array(
													'variable_name' => $row['variable_name'],
													'property' => $row['property']
													);
						}
	
						if (!empty($modifyingMethods)) {
							$modifyingFunctions[$startFunctionId]['name'] = $functionData['name'];
							
							$modifyingFunctions[$startFunctionId]['invocations'][$call_id]['invocated_variable'] = $methodInvocationData['invocated_variable'];
							$modifyingFunctions[$startFunctionId]['invocations'][$call_id]['name'] = $methodInvocationData['name'];
							
							// the method may modify itself or call another local method which modifies the object
							$modifyingFunctions[$startFunctionId]['invocations'][$call_id]['possible_methods'][$method['callee_id']]['method'] = $method['callee_name']; 
							$modifyingFunctions[$startFunctionId]['invocations'][$call_id]['possible_methods'][$method['callee_id']]['modifying_methods'] = $modifyingMethods;
						}
					}
				}
			}
		}
		
		return $modifyingFunctions;		
	}
	
	/**
	 * transitiveFunctionModifiesVariableDirectly
	 * 
	 * Finds functions which directly* modify an alias of some object
	 * *directly means without using a setter
	 * 
	 * @param integer[] $accesibleFunctions
	 * @param string[] $variableAliases
	 * @return mixed[] $modifyingFunctions
	 */
	private function transitiveFunctionModifiesVariableDirectly($functionId, $accesibleFunctions, $variableAliases)
	{		
		$modifyingFunctions = array();
		
		if (count($accesibleFunctions) > 0 && count($variableAliases) > 0) {
			$functionString = $this->buildSQLInStatementString($accesibleFunctions);
			$aliasString = $this->buildSQLInStatementString($variableAliases);
	
			$query = "
				select functions.id, functions.function_name, variable_name, property
				from modified_variables
				left join functions on modified_variables.function_id = functions.id
				where 
					function_id in ({$functionString})
				and 
					function_id != {$functionId}
				and
					variable_name in ({$aliasString})
			";
	
			$result = execute_query($query);
			while ($row = mysql_fetch_assoc($result)) {
				$modifyingFunctions[$row['id']]['name'] = $row['function_name'];
				$modifyingFunctions[$row['id']]['modified_variables'][] = array(
										'variable_name' => $row['variable_name'],
										'property' => $row['property']
										);
			}
		}
		
		return $modifyingFunctions;		
	}
	
	/**
	 * buildSQLInStatementString
	 * 
	 * Given a array of mixed values this function
	 * builds up the body for a sql in statement
	 * 
	 *  example: [..] where id in (12, 16)
	 * 
	 * @param mixed[] $values
	 * @return string $string
	 */
	private function buildSQLInStatementString($values)
	{
		$inStatement = '';
		$numberOfValues = count($values);
		
		for ($i = 0; $i < $numberOfValues; $i++) {
			$value = $values[$i];

			if (($numberOfValues - $i) > 1) {
				$inStatement .= "'{$value}', ";
			} else {
				$inStatement .= "'{$value}'";
			}
		}
		
		return $inStatement;
	}
	
	/**
	 * variableExistBeforeCall
	 * 
	 * Check if an argument that used multiple times can exist at some call location
	 * 
	 * @param string $reUsedVariable (this is the variable which is used more than once)
	 * @param string $modifiedVariable (this is the variable which gets modified - and this is an alias of the argument)
	 * @param integer $callLocation
	 */
	/**
	 */
	private function variableExistAtCall($reUsedVariable, $modifiedVariable, $callLocation)
	{
		$variableExistBeforeCall = false;

		$query = "select min(statement_number) as first_location from variable_types where variable_name = '{$reUsedVariable}'";
		$result = execute_query($query);
		while ($row = mysql_fetch_assoc($result)) {
			$statementNumber = $row['first_location'];
		}
		
		if (!empty($statementNumber) && $statementNumber < $callLocation) {
			// If the reused variable is a new instance of a class, its safe to assume it exists before any alias
			$variableExistBeforeCall = $statementNumber;
		} else {
			$intraProceduralAliases = true;
			$modifiedVariableOccurences = $this->getVariableOccurences($modifiedVariable, $intraProceduralAliases);
			// Because the reused variable is an alias for the modified variable, this one will be unset
			// Otherwise something like $a = $a would be seen as an alias between the reused variable and the modified variable
			unset($modifiedVariableOccurences[array_search($reUsedVariable, $modifiedVariableOccurences)]);
			if (count($modifiedVariableOccurences) > 0) {
				$modifiedVariableSQLString = $this->buildSQLInStatementString($modifiedVariableOccurences); 
				
				$query = "
					select min(statement_number) as first_location
					from aliases
					where 
						statement_number < {$callLocation} 
					and 
						(variable_name = '{$reUsedVariable}' and points_to in ($modifiedVariableSQLString))
					";
	
				$result = execute_query($query);
				while ($row = mysql_fetch_assoc($result)) {
					// if the variable location is before the call the variable exists 
					if ($row['first_location'] < $callLocation) {
						$variableExistBeforeCall = $row['first_location'];
					}
				}
			}
		}

		return $variableExistBeforeCall;
	}
	
	/**
	 * getAccessibleFunctions
	 * 
	 * Foreach function id in the array, get the functions the current function can transitively access
	 * If local is set to true, only transitive calls inside the class are considered - example: $this->foo();
	 * If local is set to false, all transitive calls will be considered - example: $someObject->foo(); but also $this->foo();
	 * 
	 * @param integer[] $functionIds
	 * @param bool $local
	 */
	private function getAccessibleFunctions($functionIds, $local = false)
	{
		$accessibleFunctions = array();
		if (is_array($functionIds) && count($functionIds) > 0) {
			// If local is true we only get the calls that some method makes on themself
			$table = 'function_call_transitive';
			if ($local) {
				$table = 'function_call_transitive_local';
			}
			
			$functionIdsCount = count($functionIds);
			if ($functionIdsCount == 1) {
				$query = "select callee_id from {$table} where caller_id = {$functionIds[0]}";
			} else {
				$functionString = $this->buildSQLInStatementString($functionIds);
				$query = "select distinct callee_id from {$table} where caller_id in ($functionString)";
			}
			
			$result = execute_query($query);
			$accessibleFunctions = array();
			while ($row = mysql_fetch_assoc($result)) {
				$accessibleFunctions[] = $row['callee_id'];
			}
	
			// Add the directly accessible functions
			foreach ($functionIds as $functionId) {
				if (!in_array($functionId, $accessibleFunctions)) {
					$accessibleFunctions[] = $functionId;
				}
			}
		}
		
		return $accessibleFunctions;
	}
	
	/**
	 * getIfFunctionModifiesSelf
	 * 
	 * Returns what functions modifies themself
	 * 
	 * @param integer[] $functionIds
	 */
	private function checkWhatFunctionsModifiesThemself($functionIds)
	{
		
		$modifyingMethods = array();
		if (is_array($functionIds) && count($functionIds) > 0) {
			foreach ($functionIds as $functionId) {
				$modifyingMethods = array();

				$localFunctions = $this->getAccessibleFunctions(array($functionId), true);
				$localFunctions[] = $functionId;
				
				$localFunctionString = $this->buildSQLInStatementString($localFunctions);

				$query = "
					select modified_variables.function_id, functions.function_name, modified_variables.variable_name, modified_variables.property
					from modified_variables
					left join functions on modified_variables.function_id = functions.id
					where 
						function_id in ({$localFunctionString})
					and
						variable_name = 'this'
				";
				
				$modifyingMethods = array();
				$result = execute_query($query);
				while ($row = mysql_fetch_assoc($result)) {
					$invocatedMethodId = $row['function_id'];
					$modifyingMethods[$functionId]['modifying_methods'][$invocatedMethodId]['function'] = $row['function_name'];
					$modifyingMethods[$functionId]['modifying_methods'][$invocatedMethodId]['modified_variables'][] = array(
																									'variable_name' => $row['variable_name'],
																									'property' => $row['property']
																									);
				}
				
				// If the method modifies itself or a locally reachable method modifies the object
				// add the method name
				if (key_exists($functionId, $modifyingMethods)) {
					$currentFunctionName = $this->getFunctionNameById($functionId);
					$modifyingMethods[$functionId]['name'] = $currentFunctionName; 
				}
			}
		}
		
		return $modifyingMethods;
	}
	
	/**
	 * getPossibleFunctionIdsForCallId
	 * 
	 * Return the possible function ids from the data base where a function call might refer to
	 * 
	 * @param integer $callId
	 */
	private function getPossibleFunctionIdsForCallId($callId)
	{
		$query = "select callee_id from function_calls_as_keys where call_id = {$callId}";
		$result = execute_query($query);
		$functionIds = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionIds[] = $row['callee_id'];
		}
		
		return $functionIds;
	} 
	
	/**
	 * locateMultipleUsedVariables
	 * 
	 * Locates what variables are used more than once in one functions functioncalls
	 */
	private function locateMultipleUsedVariables()
	{
		$multipleUsedVariables = array();
		$functions = $this->functions;
		$intraProceduralAliases = true;
		
		foreach ($functions as $function) {
			// reset the used variables for current function
			$usedVariables = array();
			$functionCalls = $this->getfunctionCallsWithArgumentsForFunction($function);
			
			foreach ($functionCalls as $callId => $callData) {
				// Check if the invocated object has been used already (if the call is a method invocation)
				$invocatedObject = $callData['invocated_object'];
				if (!empty($invocatedObject) && $invocatedObject != 'this') {
					$occurences = $this->getVariableOccurences($invocatedObject, $intraProceduralAliases);
					
					foreach ($occurences as $variable) {
						if (array_key_exists($variable, $usedVariables)) {
							$multipleUsedVariables[$function][$callId][$invocatedObject][$variable] = $usedVariables[$variable];
						}
					}

					$usedVariables[$invocatedObject][$callId] = array('invocation' => 1, 'statement_number' => $callData['statement_number']);
				}
				
				// Check if the arguments have been used already
				$arguments = $callData['arguments'];
				if (is_array($arguments)) {
					foreach ($callData['arguments'] as $argument) {
						$occurences = $this->getVariableOccurences($argument, $intraProceduralAliases);
						
						foreach ($occurences as $variable) {
							if (array_key_exists($variable, $usedVariables)) {
								$multipleUsedVariables[$function][$callId][$argument][$variable] = $usedVariables[$variable];
							}
						}
					}
					
					// Add the arguments to the used variable array AFTER we've handled the call
					// otherwise if one argument is used more than once in a call it would be seen as
					// multiple use of the variable but this case doesn't cause the reference prolems 
					// we are looking for
					foreach ($arguments as $argument) {
						$usedVariables[$argument][$callId] = array('invocation' => '', 'statement_number' => $callData['statement_number']);;
					}
				}
			}
		}

		return $multipleUsedVariables;
	}
	
	/**
	 *  getfunctionCallsWithArgumentsForFunction
	 *  
	 *  Gets all the functioncalls for some functions id from database
	 *  If the call is a method invocation also return the invocated object
	 * 
	 * @param integer $id
	 */
	private function getfunctionCallsWithArgumentsForFunction($id)
	{
//		$query = "select id, invocated_variable, statement_number from function_calls where caller_id = {$id} and invocated_variable != '' order by id";
		$query = "select id, invocated_variable, statement_number from function_calls where caller_id = {$id} order by id";
		$result = execute_query($query);
		$functionCalls = array();
		while ($callsRow = mysql_fetch_assoc($result)) {
			$arguments = array();
			$argQuery = "select *
						from functioncall_arguments 
						where functioncall_id = {$callsRow['id']} and
						(argument != 'int' && argument != 'real' && argument != 'string' && argument != 'bool' && argument != 'null' && argument != 'unknown')";
			$argResult = execute_query($argQuery);
			while ($argRow = mysql_fetch_assoc($argResult)) { 
				$arguments[] = $argRow['argument'];
			}
			

			$functionCalls[$callsRow['id']] = array('invocated_object' => $callsRow['invocated_variable'], 'statement_number' => $callsRow['statement_number'], 'arguments' => $arguments);
		}

		// correct the call order so we know what calls are first
		ksort($functionCalls);
		return $functionCalls;
	}

	/**
	 * getVariableOccurences
	 * 
	 * Gets the alias occurences of a variable
	 * 
	 * The alias occurences are:
	 * - The aliases of the variable (variables that point to the variable)
	 * - The variables for which the current variable an alias is 
	 * 
	 * @param string $variable
	 */
	public function getVariableOccurences($variable, $intraProceduralAliases = false)
	{
		$table = 'alias_inter_procedural_full';
		if ($intraProceduralAliases) {
			$table = 'alias_intra_procedural_full';
		} 
		
		$query = "select points_to from {$table} where variable_name = '{$variable}'";
		
		$result = execute_query($query);
		$pointsToVariables = array();
		$pointsToVariables[] = $variable;
		while ($row = mysql_fetch_assoc($result)) {
			$pointsToVariables[] = $row['points_to'];
		}

		return $pointsToVariables;
	}
}

?>