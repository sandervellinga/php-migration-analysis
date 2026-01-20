<?php

class GraphHandler
{
	private $defaultGraph = array();
	private $transitiveGraph = array();
	
	function __construct($graph)
	{
		if (is_array($graph)) {
			$this->defaultGraph = $graph;
		}
	}
	
	private function array_difference($array1, $array2)
	{
		$difference = array();
		foreach ($array1 as $key => $array) {
			if (key_exists($key, $array2)) {
				foreach ($array as $array_key => $dummyValue) {
					if (!key_exists($array_key, $array2[$key])) {
						$difference[$key][$array_key] = '';
					}
				}
			} else {
				$difference[$key] = $array1[$key];
			}
		}
		
		return $difference;
	}
	
	/**
	 * getTransitiveGraph
	 * 
	 * Builds and returns a transitive graph from the input graph
	 */
	public function getTransitiveGraph($checkRecursiveAlgorithm = false)
	{
//		$transitiveGraph = $this->buildTransitiveGraphRecursive();
		$transitiveGraph = $this->buildTransitiveGraphIterative($this->defaultGraph);
		
		// the above method is faster, use method below to check validity of the algorithm
		if ($checkRecursiveAlgorithm) {
			$iterativeGraph = $this->buildTransitiveGraphIterative($this->defaultGraph);

			if ($transitiveGraph != $iterativeGraph) {
				echo '<pre>';
				echo 'WARNING: Recursive algorithm to calculate transitive closure might be corrupt <br />';
				echo '<p>DIFFERENCE: </p>';
				
				echo 'Recursive compared to iterative<br />';
				print_r($this->array_difference($transitiveGraph, $iterativeGraph));
				
				echo '<br />';
				
				echo 'Iterative compared to recursive<br />';
				print_r($this->array_difference($iterativeGraph, $transitiveGraph));
				
				echo '<br />';
				
				echo 'iterative graph: <br />';
				print_r($iterativeGraph);
				
				echo '<br />';
				
				echo 'recursive graph: <br />';
				print_r($transitiveGraph);
				die;
			}
		}
		
		return $transitiveGraph;
	}
	
	/**
	 * buildTransitiveGraphIterative
	 * 
	 * Calculate the transitive graph so we can see what nodes can
	 * be reached from a certain node
	 * 
	 * A iterative method is used (function composition)
	 */
	private function buildTransitiveGraphIterative($defaultGraph)
	{
		$transitiveGraph = $defaultGraph;
		$tempTransitiveGraph = array();
		// As long as we find new edges, 	
		while ($tempTransitiveGraph != $transitiveGraph) {
			$tempTransitiveGraph = $transitiveGraph;
			foreach ($transitiveGraph as $parentId => $childs) {
				if (isset($childs)) {
					foreach ($childs as $childId => $childDummy) {
						if (isset($defaultGraph[$childId])) {
							foreach ($defaultGraph[$childId] as $subChildId => $subChildDummy) {
								if ($parentId != $subChildId) {
									$transitiveGraph[$parentId][$subChildId] = '';
								}
							}
						}
					}
				}
			}
		}

		return $transitiveGraph;
	}
	
	/**
	 * buildTransitiveGraphRecursive
	 * 
	 * Calculate the transitive graph so we can see what nodes can
	 * be reached from a certain node 
	 * 
	 * A recursive method is used
	 */
	private function buildTransitiveGraphRecursive()
	{
		$defaultGraph = $this->defaultGraph;

		reset($defaultGraph);
		foreach ($defaultGraph as $parentId => $childs) {

			// If the node isn't done before
			if (!key_exists($parentId, $this->transitiveGraph)) {
				$transitiveChilds = $this->traverseChilds($childs, array(0 => $parentId));
				
				// If there is a loop, all nodes in the loop are childs of each other
				// Because of the recursive nature of this algorithm we need to fix a different way
				if (key_exists($parentId, $transitiveChilds)) {
					$this->recalculateTransitiveNodesInLoop($transitiveChilds);
				} elseif (count($transitiveChilds) > 0) {
					$this->transitiveGraph[$parentId] = $transitiveChilds;
				}
			}
		}
		
		return $this->transitiveGraph;
	}
	
	/**
	 * recalculateTransitiveNodesInLoop
	 * 
	 * When some loop is found in the transitive graph, the childs of the nodes
	 * in the loop need to be recalculated
	 * 
	 * @param integer $parentId
	 * @param integer[] $transitiveNodes
	 */
	private function recalculateTransitiveNodesInLoop($nodes) 
	{
		$graph = array();
		// Get the default edges for the vertices in the loop
		foreach ($nodes as $nodeId => $dummyDetails) {
			if (count($this->defaultGraph[$nodeId]) > 0) {
				$graph[$nodeId] = $this->defaultGraph[$nodeId];
			}
		}

		// Fix the transitive childs for the nodes which are in the loop
		$transitiveForAllGraph = $this->buildTransitiveGraphIterative($graph);

		// Overwrite the transitive childs for the nodes that are in the loop
		foreach ($transitiveForAllGraph as $graphParentId => $graphChilds) {
			$this->transitiveGraph[$graphParentId] = $graphChilds;
		}
	}
	
	/**
	 * traverseChilds
	 * 
	 * Recursively traverse through the child nodes of some node
	 */
	private function traverseChilds($childs, $visitedNodes)
	{
		$defaultGraph = $this->defaultGraph;
		$nodesReachableByParent = array();

		if (count($childs) > 0) {
			reset($childs);
			foreach ($childs as $childid => $dummyDetails) {
				// Ofcourse the direct childs can by visited by the parent
				$nodesReachableByParent[$childid] = '';
				
				// Check for loop
				if (!in_array($childid, $visitedNodes)) {
					$visitedNodes[] = $childid;
					
					// Check if the reachable vertices for this vertex already have been calculated
					if (!key_exists($childid, $this->transitiveGraph)) {
						$subChilds = $this->traverseChilds($defaultGraph[$childid], $visitedNodes);
						
						if (count($subChilds) > 0) {
							// If there is a loop, all nodes in the loop are childs of each other
							// Because of the recursive nature of this algorithm we need to fix a different way
							if (key_exists($childid, $subChilds)) {
								$this->recalculateTransitiveNodesInLoop($subChilds);
							} else {
								// Save the childs of the current node so we don't need to recalculate them
								$this->transitiveGraph[$childid] = $subChilds;
							}
							// The nodes reachable by the parent are the direct childs plus the childs of the childs etc.
							$nodesReachableByParent = $nodesReachableByParent + $subChilds;
						}
					} elseif (is_array($this->transitiveGraph[$childid])) {
						// Reachable vertices for current child are already calculated so reuse them
						$nodesReachableByParent = $nodesReachableByParent + $this->transitiveGraph[$childid];
					}
				} else {
					// being here means there is a cycle in the graph
					$this->recalculateTransitiveNodesInLoop(array_flip($visitedNodes));
					if (key_exists($childId, $this->transitiveGraph)) {
						$nodesReachableByParent = $this->transitiveGraph[$childId];
					}
				}
			}
		}
		
		return $nodesReachableByParent;
	}
}

?>