<?php 
set_time_limit(0);
$start = (float) array_sum(explode(' ', microtime()));

require_once 'Smarty.class.php';
require_once 'classes/IncludeHandler.php';
require_once 'classes/FunctionCallHandler.php';
require_once 'classes/AliasHandler.php';
require_once 'classes/PHPAnalyser.php';

$link = mysql_connect('localhost', 'root', 'public');
if (!$link) {
    die('Could not connect: ' . mysql_error());
}

mysql_select_db('phpanalysis_extended', $link);
//mysql_select_db('modifiedrealcase', $link);

// if delete is set, we will delete everthing from tables
if (isset($_GET['delete']) && $_GET['delete']) {
	mysql_query("TRUNCATE TABLE alias_inter_procedural");
	mysql_query("TRUNCATE TABLE alias_inter_procedural_full");
	mysql_query("TRUNCATE TABLE alias_intra_procedural_full");
	mysql_query("TRUNCATE TABLE alias_types");
	mysql_query("TRUNCATE TABLE aliases");
	mysql_query("TRUNCATE TABLE files");
	mysql_query("TRUNCATE TABLE function_call_transitive");
	mysql_query("TRUNCATE TABLE function_call_transitive_local");
	mysql_query("TRUNCATE TABLE function_calls");
	mysql_query("TRUNCATE TABLE function_calls_as_keys");
	mysql_query("TRUNCATE TABLE functioncall_arguments");
	mysql_query("TRUNCATE TABLE functions");
	mysql_query("TRUNCATE TABLE include_transitive");	
	mysql_query("TRUNCATE TABLE includes");
	mysql_query("TRUNCATE TABLE modified_variables");
	mysql_query("TRUNCATE TABLE variable_types");
	
	header('Location: http://analyse');
}

if (isset($_GET['calculate_all']) && $_GET['calculate_all'] == 1) {
	$includehandler = new IncludeHandler();
	$includehandler->calculateAndSaveTransitiveIncludes();

	$functionCallHandler = new FunctionCallHandler();
	$aliasHandler = new AliasHandler();
	$aliasHandler->calculateAndSaveIntraProceduralAliases();
	$aliasTypes = $aliasHandler->calculateAndSaveInterProceduralAliasesAndTypes();
	
	
	$functionCallsTemp = array();
	$functionCallsWithIds = $functionCallHandler->calculateAndSaveFunctionCallsAsKeys($aliasTypes);

	while ($functionCallsTemp != $functionCallsWithIds) {
		$functionCallsTemp = $functionCallsWithIds;

		// The function calls as keys table might be altered so we need the aliashandler to update its data
		$aliasHandler->reset();
		$aliasTypes = $aliasHandler->calculateAndSaveInterProceduralAliasesAndTypes();
		
		$functionCallHandler->setAliasTypes($aliasTypes);
		$functionCallsWithIds = $functionCallHandler->calculateAndSaveFunctionCallsAsKeys();
	}

	$functionCallHandler->calculateAndSaveTransitiveFunctionCalls();
	$functionCallHandler->calculateAndSaveLocalTransitiveFunctionCalls();
}

$locateModifiedVariables = false;
$modifiedVariables = array();
if ($_GET['locate_reference_problems'] && $_GET['locate_reference_problems'] == 1) {
	$locateModifiedVariables = true;
	$phpAnalyser = new PHPAnalyser();
	$modifiedVariables = $phpAnalyser->calculateAndSaveMultipleUsedVariables();
}

// status information
$filesResult = execute_query('SELECT * FROM files;');
$filesCount = mysql_num_rows($filesResult);

$includesResult = execute_query('SELECT * FROM includes;');
$includesCount = mysql_num_rows($includesResult);

$includeTransitiveResult = execute_query('SELECT * FROM include_transitive;');
$includeTransitiveCount = mysql_num_rows($includeTransitiveResult);

$functionCallsResult = execute_query('SELECT * FROM function_calls;');
$functionCallsCount = mysql_num_rows($functionCallsResult);

$functionCallsAsKeysResult = execute_query('SELECT * FROM function_calls_as_keys;');
$functionCallsAsKeysCount = mysql_num_rows($functionCallsAsKeysResult);

$functionCallsTransitiveResult = execute_query('SELECT * FROM function_call_transitive;');
$functionCallsTransitiveCount = mysql_num_rows($functionCallsTransitiveResult);

mysql_close($link);

$end = (float) array_sum(explode(' ',microtime()));
$processing_time = sprintf("%.4f", ($end-$start));



// handle the output
$smarty = new Smarty();

$smarty->assign('files_count', $filesCount);
$smarty->assign('includes_count', $includesCount);
$smarty->assign('includes_transitive_count', $includeTransitiveCount);
$smarty->assign('function_calls_count', $functionCallsCount);
$smarty->assign('function_calls_as_keys_count', $functionCallsAsKeysCount);
$smarty->assign('function_call_transitive_count', $functionCallsTransitiveCount);

$smarty->assign('locate_modified_variables', $locateModifiedVariables);
$smarty->assign('modified_variables', $modifiedVariables);

$smarty->assign('processing_time', $processing_time);
$smarty->assign('memory_usage', memory_get_usage());
$smarty->display('analyse.tpl');


// common functions

/**
 * execute_query
 * 
 * Executes a mysql query and takes care of the error handling
 */
function execute_query($query)
{
	$result = mysql_query($query);
	if (!$result) {
//		echo '<pre>';
//		var_dump(debug_backtrace());
//		echo '</pre>';
	    $message  = 'Invalid query: ' . mysql_error() . "<br />";
	    $message .= 'Whole query: ' . $query;
	    die($message);
	}
	
	return $result;
}

/**
 * log
 * 
 * Writes a message to the logfile
 */
function logMsg($message)
{
	$handleLog = fopen('log.txt', 'a');
	fwrite($handleLog, '['. date('H:i:s') . '] ');
	fwrite($handleLog, "\r\n");
	fclose($handleLog);
}

?>