<?php

require_once 'GraphHandler.php';

class AliasHandler
{
	private $functionCalls = array();
	private $functionCallArguments = array();
	private $aliasesWithInversion = array();
	private $aliasesWithoutInversion = array();
	private $variableTypes = array();
	
	// this is what we're generating
	private $transitiveAliases = array();
	private $aliasTypes = array();
	
	/**
	 * Constructor
	 */
	function __construct()
	{
		$this->setDatabaseData();
	}
	
	public function calculateAndSaveIntraProceduralAliases()
	{
		mysql_query("TRUNCATE TABLE aliases_intra_procedural_full");
		$aliases = $this->aliasesWithInversion;
				
		$graphHandler = new GraphHandler($aliases);
		$transitiveAliases = $graphHandler->getTransitiveGraph();
		
		foreach ($transitiveAliases as $alias => $pointsTo) {
			if (count($pointsTo) > 0) {
				foreach ($pointsTo as $pointsToVariable => $dummy) {
					execute_query("INSERT INTO alias_intra_procedural_full (variable_name, points_to) VALUES ('{$alias}', '{$pointsToVariable}');");
				}
			}
		}
	}
	
	/**
	 * calculateAndSaveTransitiveAliases
	 * 
	 * Starts the inter procedural alias analysis and saves data to database
	 */
	public function calculateAndSaveInterProceduralAliasesAndTypes()
	{
		mysql_query("TRUNCATE TABLE alias_inter_procedural");
		mysql_query("TRUNCATE TABLE alias_inter_procedural_full");
		mysql_query("TRUNCATE TABLE alias_types");	
		
		$interProceduralAliasesWithInversion = $this->performInterProceduralAliasAnalysis();
		$graphHandler = new GraphHandler($interProceduralAliasesWithInversion);
		$transitiveAliasesWithInversion = $graphHandler->getTransitiveGraph();
		
		foreach ($transitiveAliasesWithInversion as $alias => $pointsTo) {
			if (count($pointsTo) > 0) {
				foreach ($pointsTo as $pointsToVariable => $dummy) {
					execute_query("INSERT INTO alias_inter_procedural_full (variable_name, points_to) VALUES ('{$alias}', '{$pointsToVariable}');");
				}
			}
		}
		
		$useInversion = false;
		$interProceduralAliasesWithoutInversion = $this->performInterProceduralAliasAnalysis($useInversion);
		$graphHandler = new GraphHandler($interProceduralAliasesWithoutInversion);
		$transitiveAliasesWithoutInversion = $graphHandler->getTransitiveGraph();
		
		foreach ($transitiveAliasesWithoutInversion as $alias => $pointsTo) {
			if (count($pointsTo) > 0) {
				foreach ($pointsTo as $pointsToVariable => $dummy) {
					execute_query("INSERT INTO alias_inter_procedural (variable_name, points_to) VALUES ('{$alias}', '{$pointsToVariable}');");
				}
			}
		}
		
		$this->aliasTypes = $this->performAliasTypeAnalysis();
		
		$aliasTypes = $this->aliasTypes;
		foreach ($aliasTypes as $alias => $types) {
			if (count($types) > 0) {
				foreach ($types as $type => $dummy) {
					execute_query("INSERT INTO alias_types (variable_name, variable_type) VALUES ('{$alias}', '{$type}');");
				}
			}
		}
		
		return $aliasTypes;
	}
	
	/**
	 * reset
	 * 
	 * Resets some properties when we're recalculating the aliases
	 */
	public function reset()
	{
		$this->functionCalls = array();
		$this->interProceduralAliases = array();
		$this->transitiveAliases = array();
		$this->aliasTypes = array();
		
		$result = execute_query("select * from function_calls_as_keys left join functions on function_calls_as_keys.callee_id = functions.id");
		$functionCalls = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionCalls[] = array('call_id' => $row['call_id'], 'callee_id' => $row['callee_id'], 'callee_parameters' =>$row['parameters']);
		}
		$this->functionCalls = $functionCalls;
	}
	
	/**
	 * performAliasTypeAnalysis
	 * 
	 * Calculates the possible types for each variable
	 */
	private function performAliasTypeAnalysis()
	{
		$variableTypes = $this->variableTypes;
		
		$query = "	select
					alias_inter_procedural.variable_name,
					variable_types.variable_type
					from alias_inter_procedural
					left join variable_types on alias_inter_procedural.points_to = variable_types.variable_name
					where variable_types.variable_type is not null";
		
		$result = execute_query($query);
		$aliasTypes = array();
		while ($row = mysql_fetch_assoc($result)) {
			$aliasTypes[$row['variable_name']][$row['variable_type']] = '';
		}
		
		foreach ($variableTypes as $variableName => $variableTypes) {
			if (isset($aliasTypes[$variableName])) {
				$aliasTypes[$variableName] = $aliasTypes[$variableName] + $variableTypes;  
			} else {
				$aliasTypes[$variableName] = $variableTypes;
			}
		}
		
		return $aliasTypes;
	}
	
	/**
	 * setDatabaseData
	 * 
	 * Retrieves the functioncalls/arguments, the alias and variable data from the database
	 */
	private function setDatabaseData()
	{
		$result = execute_query("select * from function_calls_as_keys left join functions on function_calls_as_keys.callee_id = functions.id");
		$functionCalls = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionCalls[] = array('call_id' => $row['call_id'], 'callee_id' => $row['callee_id'], 'callee_parameters' =>$row['parameters']);
		}
		$this->functionCalls = $functionCalls;
		
		$result = execute_query("select * from functioncall_arguments");
		$functionCallArguments = array();
		while ($row = mysql_fetch_assoc($result)) {
			$functionCallArguments[$row['functioncall_id']][] = $row['argument'];
		}
		$this->functionCallArguments = $functionCallArguments;
		
		$result = execute_query("select * from aliases");
		$aliasesWithInversion = array();
		while ($row = mysql_fetch_assoc($result)) {
			$aliasesWithInversion[$row['variable_name']][$row['points_to']] = '';
			
			if (!$row['inverted']) {
				$aliasesWithoutInversion[$row['variable_name']][$row['points_to']] = '';
			}
		}
		$this->aliasesWithInversion = $aliasesWithInversion;
		$this->aliasesWithoutInversion = $aliasesWithoutInversion;
		
		
		
		$result = execute_query("select * from variable_types");
		$variableTypes = array();
		while ($row = mysql_fetch_assoc($result)) {
			$variableTypes[$row['variable_name']][$row['variable_type']] = '';
		}
		$this->variableTypes = $variableTypes;
	}
	
	/**
	 * performInterProceduralAliasAnalysis
	 * 
	 * Links the function call arguments to the function definition parameters
	 */
	private function performInterProceduralAliasAnalysis($useInversion = true)
	{
		$functionCalls = $this->functionCalls;
		$callArguments = $this->functionCallArguments;
		
		if ($useInversion) {
			$interProceduralAliases = $this->aliasesWithInversion;
		} else {
			$interProceduralAliases = $this->aliasesWithoutInversion;
		}
		
		reset($functionCalls);
		foreach ($functionCalls as $call) {
			if (!empty($call['callee_parameters'])) {
				$parameters = explode(',', $call['callee_parameters']);
				$arguments = $callArguments[$call['call_id']];

				// Loop through the arguments to pair up argument / parameter
				// It might be possible that there is an argument but no parameter so we need to check this
				// This happens when we have two functions with the same name but different parameters
				if (is_array($arguments)) {
					reset($arguments);
					foreach ($arguments as $key => $argument) {
						if (isset($parameters[$key]) && $argument != 'int' && $argument != 'real' && $argument != 'string' && $argument != 'bool' && $argument != 'null' && $argument != 'unknown') {
							$interProceduralAliases[$call['callee_id'] . $parameters[$key]][$argument] = '';
							// also add inverted alias
							$interProceduralAliases[$argument][$call['callee_id'] . $parameters[$key]] = '';
						}
					}
				}
			}
		}
		
		return $interProceduralAliases;
	}
}

?>