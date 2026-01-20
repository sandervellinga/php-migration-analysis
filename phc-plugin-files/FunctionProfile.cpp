/*
 * FunctionProfile.h
 *
 *  Created on: July, 2009
 *      Author: S. Vellinga
 */

#include "FunctionProfile.h"

FunctionProfile::FunctionProfile(std::string name)
{
	this->setName(name);
	this->modifyingFunction = false;
}

void FunctionProfile::setName(std::string name)
{
	this->name = name;
}

std::string FunctionProfile::getName()
{
	return this->name;
}

void FunctionProfile::setModifyingFunction(bool modifying)
{
	this->modifyingFunction = modifying;
}

bool FunctionProfile::getModifyingFunction()
{
	return this->modifyingFunction;
}

bool FunctionProfile::argumentExists(std::string name)
{
	std::vector<std::string> arguments = this->getArguments();
	for (int argindex = 0; argindex < arguments.size(); argindex++) {
		std::string argument = arguments[argindex];
		if (name == argument) {
			return true;
		}
	}
	return false;
}

bool FunctionProfile::assignmentExists(std::string name)
{
	std::vector<std::string> assignments = this->getAssignments();
	for (int assignindex = 0; assignindex < assignments.size(); assignindex++) {
		std::string assignment = assignments[assignindex];
		if (name == assignment) {
			return true;
		}
	}
	return false;
}

std::string FunctionProfile::reAssignmentExists(std::string name)
{
	std::map<std::string, std::vector<std::string> > reassignments = this->getReAssignments();
    for (std::map<std::string, std::vector<std::string> >::iterator iter = reassignments.begin(); iter != reassignments.end(); ++iter ) {
    	for (int reassignindex = 0; reassignindex < (*iter).second.size(); reassignindex++)
    		if (name == (*iter).second[reassignindex]) {
    			return (*iter).first;
    		}
    }
    
    return "";
}

bool FunctionProfile::callParameterExists(std::string name)
{
	std::map<std::string, std::vector<std::string> >::iterator iter;
	iter = this->call_parameters.find(name);
	if (iter != this->call_parameters.end()) {
			return true;
	}
	return false;
}

bool FunctionProfile::callParameterExistsAsReAssignment(std::string name)
{
	bool exists = false;
	std::string originalVariable = this->reAssignmentExists(name);
	if (originalVariable != "") {
		// First check if the original variable exists, else check if reassignments exists as call parameter
		if (this->callParameterExists(originalVariable)) {
			exists = true;
		} else {
			std::vector<std::string> reassignments = this->getReAssignments() [originalVariable];
			for (int i = 0; i < reassignments.size(); i++) {
				std::string reassignment = reassignments[i];
				if (this->callParameterExists(reassignment)) {
					exists = true;
				}
			}
		}
	}
	
	return exists;
}

void FunctionProfile::addArgument(std::string argument)
{
	this->arguments.push_back(argument);
}

void FunctionProfile::addFunctionCall(std::string functionname, int type, std::string target)
{
	FunctionCall* functioncall = new FunctionCall(functionname, type, target);
	this->functioncalls.push_back(functioncall);
}

void FunctionProfile::addAssignment(std::string variablename)
{
	this->assignments.push_back(variablename);
}

void FunctionProfile::addReAssignment(std::string originalvariable, std::string newvariable)
{
	this->reassignments[originalvariable].push_back(newvariable);
}

void FunctionProfile::addCallParameter(std::string parametername, std::string methodname)
{
	this->call_parameters[parametername].push_back(methodname);
}

std::vector<std::string> FunctionProfile::getArguments()
{
	return this->arguments;
}

std::vector<FunctionCall*> FunctionProfile::getFunctionCalls()
{
	return this->functioncalls;
}

std::vector<std::string> FunctionProfile::getAssignments()
{
	return this->assignments;
}

std::map<std::string, std::vector<std::string> > FunctionProfile::getReAssignments()
{
	return this->reassignments;
}

std::map<std::string, std::vector<std::string> > FunctionProfile::getCallParameters()
{
	return this->call_parameters;
}
