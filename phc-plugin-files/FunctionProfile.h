/*
 * FunctionProfile.h
 *
 *  Created on: July, 2009
 *      Author: S. Vellinga
 */

#ifndef _FUNCTIONPROFILE_H_
#define _FUNCTIONPROFILE_H_


#include "/usr/include/mysql++/mysql++.h"
#include "FunctionCall.h"

#include <string>
#include <vector>
#include <map>

class FunctionProfile
{
private:
	std::string name;
	bool modifyingFunction;
	std::vector<std::string> arguments;
	std::vector<FunctionCall*> functioncalls;
	std::vector<std::string> assignments;
//	std::vector<std::string> reassignments;
	std::map<std::string, std::vector<std::string> > reassignments;
	std::map<std::string, std::vector<std::string> > call_parameters;

public:
	FunctionProfile(std::string name);

	void setName(std::string name);
	std::string getName();
	void setModifyingFunction(bool modifying);
	bool getModifyingFunction();

	bool argumentExists(std::string name);
	bool assignmentExists(std::string name);
	std::string reAssignmentExists(std::string name);
	bool callParameterExists(std::string name);
	bool callParameterExistsAsReAssignment(std::string name);
	
	void addArgument(std::string argument);
	void addFunctionCall(std::string functionname, int type, std::string target);
	void addAssignment(std::string variablename);
	void addReAssignment(std::string originalvariable, std::string newvariable);
	void addCallParameter(std::string parametername, std::string methodname);
	
	std::vector<std::string> getArguments();
	std::vector<FunctionCall*> getFunctionCalls();
	std::vector<std::string> getAssignments();
	std::map<std::string, std::vector<std::string> > getReAssignments();
	std::map<std::string, std::vector<std::string> > getCallParameters();
};


#endif
