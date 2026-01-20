{literal}
<script language="javascript">

	function toggleDiv (divid) {
		if (document.getElementById(divid).style.display == 'none') {
			document.getElementById(divid).style.display = 'block';
		} else {
			document.getElementById(divid).style.display = 'none';
		}
	}

	function toggleAll(display) {
		if (display == 'show' || display == 'hide') {
			if (display == 'show') {
				var action = 'block';
			} else {
				var action = 'none';
			}
			
			var tableList = document.getElementsByTagName("table");
	
			for(var a = 0; a < tableList.length; a++) {
				var tableId = tableList[a].id.split("_");
				if(tableId[0] == 'details') {
					tableList[a].style.display = action;
				}
			}
		}
	}

  
</script>
{/literal}

<html>
<head><title>phpanalyse</title></head>
<body style="font-family:Arial; font-size:12px">
	<table style="font-size:12px; background-color:silver" border=0>
		<tr>
			<td width='125'>Files: {$files_count}</td>
			<td width='125'>Includes: {$includes_count}</td>
			<td width='175'>Transitive Includes: {if $includes_transitive_count==0}-{else}{$includes_transitive_count}{/if}</td>
			<td width='150'>Function calls: {if $function_calls_count==0}-{else}{$function_calls_count}{/if}</td>
			<td width='150'>Calls as keys: {if $function_calls_as_keys_count==0}-{else}{$function_calls_as_keys_count}{/if}</td>
			<td width='175'>Transitive calls: {if $function_call_transitive_count==0}-{else}{$function_call_transitive_count}{/if}</td>
		</tr>
	</table>
	<table style="font-size:12px" border=0>
		<tr>
			<td width='75'><a style="text-decoration: none" href='index.php?delete=1'>delete all</a></td>
			<td width='150'><a style="text-decoration: none" href='index.php?calculate_all=1'>analyse php-source</a></td>
			<td width='175'><a style="text-decoration: none" href='index.php?locate_reference_problems=1'>locate reference problems</a></td>
			
			{if count($modified_variables) > 0}
			<td width='100'><a href="javascript:;" onmousedown="toggleAll('show');">show all details</a></a></td>
			<td width='100'><a href="javascript:;" onmousedown="toggleAll('hide');">hide all details</a></a></td>
			{/if}
		</tr>
	</table>
	
	{if count($modified_variables) > 0}
	<p>Warning, {$modified_variables|@count} possible spots found which could cause different behavior in PHP5.</p>
	<table style="font-size:12px">
		<tr>
			<td><b>LOCATIONS:</b></td>
		</tr>
		{foreach from=$modified_variables key=itemNR item=spot}
			{if $spot.type == 1}
			<tr>
				<td colspan=2><b>METHOD INVOCATION</b></td>
			</tr>
			<tr>
				<td>Location: </td>
				<td>{$spot.location}</td>
			</tr>
			<tr>
				<td>Changed behavior site: </td>
				<td>At call "{$spot.reuse_call}"({$spot.reuse_call_id}), the object to which variable "{$spot.reuse_variable}" points could be changed</td>
			</tr>
			<tr>
				<td>Changed behavior cause: </td>
				<td>The call "{$spot.original_call}"({$spot.original_call_id}) changes object to which variable "{$spot.original_variable}" points</td>
			</tr>
			<tr>
				<td>Matching: </td>
				<td>This call is matched to {$spot.modifying_functions|@count} function(s) <a href="javascript:;" onmousedown="toggleDiv('details_' + {$itemNR});">(details)</a></td>
			</tr>
			
			<tr>
				<td>&nbsp;</td>
				<td>
				<table id="details_{$itemNR}" style="display:none;font-size:12px">
				{foreach from=$spot.modifying_functions key=possibleMethodId item=possibleMethod}
			
					<tr>
						<td>Name: </td>
						<td>{$possibleMethod.name}({$possibleMethodId})</td>
					</tr>
					
					{foreach from=$possibleMethod.modifying_methods key=modifyingMethodId item=modifyingMethod}
					<tr>
						<td>&nbsp;</td>
						<td>
						<table style="font-size:12px">
						{if $modifyingMethodId == $possibleMethodId}
							<tr>
								<td>Modified variables: </td>
								<td>This method modifies {$modifyingMethod.modified_variables|@count} properties </td>
							</tr>
							{foreach from=$modifyingMethod.modified_variables item=variable}
							<tr>
								<td>&nbsp;</td>
								<td>
									{$variable.variable_name}->{$variable.property}
								</td>
							</tr>
							{/foreach}
						{else}
							<tr>
								<td>Local call: </td>
								<td>This method invocation calls other locally reachable method which modifies {$modifyingMethod.modified_variables|@count} properties </td>
							</tr>
							<tr>
								<td>Method name: </td>
								<td>{$modifyingMethod.function}</td>
							</tr>
							{foreach from=$modifyingMethod.modified_variables item=variable}
							<tr>
								<td>&nbsp;</td>
								<td>
									{$variable.variable_name}->{$variable.property}
								</td>
							</tr>
							{/foreach}										
						{/if}
						</table>
						</td>
					</tr>
					{/foreach}
				{/foreach}
				</table>
				</td>
			</tr>
			<tr>
				<td>&nbsp;</td>
			</tr>
			{/if}		
		
		
			{if $spot.type == 2}
			<tr>
				<td colspan=2><b>FUNCTION CALL WHICH DIRECTLY MODIFIES AN OBJECT</b></td>
			</tr>
			<tr>
				<td>Location: </td>
				<td>{$spot.location}</td>
			</tr>
			<tr>
				<td>Changed behavior site: </td>
				<td>At call "{$spot.reuse_call}"({$spot.reuse_call_id}), the object to which variable "{$spot.reuse_variable}" points could be changed</td>
			</tr>
			<tr>
				<td>Changed behavior cause: </td>
				<td>The call "{$spot.original_call}"({$spot.original_call_id}) changes object to which variable "{$spot.original_variable}" points</td>
			</tr>
			<tr>
				<td>Matching: </td>
				<td>This call is matched to {$spot.modifying_functions|@count} function(s) <a href="javascript:;" onmousedown="toggleDiv('details_' + {$itemNR});">(details)</a></td>
			</tr>

			<tr>
				<td>&nbsp;</td>
				<td>
				<table id="details_{$itemNR}" style="display:none;font-size:12px">			
				{foreach from=$spot.modifying_functions key=functionId item=function}
					<tr>
						<td>Name: </td>
						<td>{$function.name}({$functionId})</td>				
					</tr>
					<tr>
						<td>Modified variables: </td>
						<td>This method modifies {$function.modified_variables|@count} properties </td>
					</tr>
					{foreach from=$function.modified_variables item=variable}
					<tr>
						<td>&nbsp;</td>
						<td>
							{$variable.variable_name}->{$variable.property}
						</td>
					</tr>
					{/foreach}
				{/foreach}
				</table>
				</td>
			</tr>
			<tr>
				<td>&nbsp;</td>
			</tr>
			{/if}
			
			{if $spot.type == 3}
			<tr>
				<td colspan=2><b>FUNCTION CALL WHICH MODIFIED OBJECT THROUGH SETTER</b></td>
			</tr>
			<tr>
				<td>Location: </td>
				<td>{$spot.location}</td>
			</tr>
			<tr>
				<td>Changed behavior site: </td>
				<td>At call "{$spot.reuse_call}"({$spot.reuse_call_id}), the object to which variable "{$spot.reuse_variable}" points could be changed</td>
			</tr>
			<tr>
				<td>Changed behavior cause: </td>
				<td>The call "{$spot.original_call}"({$spot.original_call_id}) changes object to which variable "{$spot.original_variable}" points</td>
			</tr>
			<tr>
				<td>Matching: </td>
				<td>This call is matched to {$spot.modifying_functions|@count} function(s) <a href="javascript:;" onmousedown="toggleDiv('details_' + {$itemNR});">(details)</a></td>
			</tr>
						
			<tr>
				<td>&nbsp;</td>
				<td>
				<table id="details_{$itemNR}" style="display:none;font-size:12px">			
				{foreach from=$spot.modifying_functions key=functionId item=function}
					<tr>
						<td>Name: </td>
						<td>{$function.name}({$functionId})</td>				
					</tr>
					<tr>
						<td>Invocations: </td>
						<td>This function performs {$function.invocations|@count} method invocation(s) which could change the object</td>
					</tr>
					
					{foreach from=$function.invocations key=callId item=functionData}
					<tr>
						<td>&nbsp;</td>
						<td>
						<table style="font-size:12px">
							<tr>
								<td>Invocation: </td>
								<td>{$functionData.invocated_variable}->{$functionData.name}({$callId})</td>
							</tr>
							<tr>
								<td>Matching: </td>
								<td>This method invocation is matched to {$functionData.possible_methods|@count} function(s)</td>
							</tr>
							
							{foreach from=$functionData.possible_methods key=possibleMethodId item=possibleMethod}
							<tr>
								<td>&nbsp;</td>
								<td>
								<table style="font-size:12px">
									<tr>
										<td>Name: </td>
										<td>{$possibleMethod.method}({$possibleMethodId})</td>
									</tr>
									
									{foreach from=$possibleMethod.modifying_methods key=modifyingMethodId item=modifyingMethod}
									<tr>
										<td>&nbsp;</td>
										<td>
										<table style="font-size:12px">
										{if $modifyingMethodId == $possibleMethodId}
											<tr>
												<td>Modified variables: </td>
												<td>This method modifies {$modifyingMethod.modified_variables|@count} properties </td>
											</tr>
											{foreach from=$modifyingMethod.modified_variables item=variable}
											<tr>
												<td>&nbsp;</td>
												<td>
													{$variable.variable_name}->{$variable.property}
												</td>
											</tr>
											{/foreach}
										{else}
											<tr>
												<td>Local call: </td>
												<td>This method invocation calls other locally reachable method which modifies {$modifyingMethod.modified_variables|@count} properties </td>
											</tr>
											<tr>
												<td>Method name: </td>
												<td>{$modifyingMethod.function}</td>
											</tr>
											{foreach from=$modifyingMethod.modified_variables item=variable}
											<tr>
												<td>&nbsp;</td>
												<td>
													{$variable.variable_name}->{$variable.property}
												</td>
											</tr>
											{/foreach}										
										{/if}
										</table>
										</td>
									</tr>
									{/foreach}
								</table>
								</td>
							</tr>
							{/foreach}
							
						</table>
						</td>
					</tr>
					{/foreach}
				{/foreach}
				</table>
				</td>
			</tr>
			<tr>
				<td>&nbsp;</td>
			</tr>
			{/if}
		{/foreach}
	</table>
	{elseif $locate_modified_variables}
		<p>Alright! no possible spots found that could cause different behavior in PHP5.</p>
	{/if}
	
	{if $processing_time < 60}
		<p>Processing time: {$processing_time} seconds</p>
	{else}
		<p>Processing time: {math equation="floor($processing_time / 60)"}m  {math equation="$processing_time % 60"}s</p>
	{/if}
	
	{if ($memory_usage < 1024)}
		<p>Memory usage: {$memory_usage} bytes</p>
	{elseif $memory_usage < 1048576}
		<p>Memory usage: {math equation="round($memory_usage/1024,2)"} kilobytes</p>
	{else}
		<p>Memory usage: {math equation="round($memory_usage/1048576,2)"} megabytes</p>
	{/if} 
		
</body>
</html>