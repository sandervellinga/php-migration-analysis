/*
 * FunctionCall.cpp
 *
 *  Created on: Aug 27, 2009
 *      Author: user
 */

#include "FunctionCall.h"

FunctionCall::FunctionCall(std::string called_function, int type, std::string used_variables)
{
	this->called_function = called_function;
	this->type = type;
	this->used_variables = used_variables;
}

std::string FunctionCall::getCalledFunction()
{
	return this->called_function;
}

int FunctionCall::getType()
{
	return this->type;
}

std::string FunctionCall::getUsedVariables()
{
	return this->used_variables;
}
