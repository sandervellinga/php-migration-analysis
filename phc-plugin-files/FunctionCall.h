/*
 * FunctionCall.h
 *
 *  Created on: Aug 27, 2009
 *      Author: S. Vellinga
 */

#ifndef FUNCTIONCALL_H_
#define FUNCTIONCALL_H_

#include <string>

class FunctionCall
{
private:
	std::string called_function;
	int type;
	std::string used_variables;
public:
	FunctionCall(std::string called_function, int type, std::string used_variables);

	std::string getCalledFunction();
	int getType();
	std::string getUsedVariables();
};
#endif /* FUNCTIONCALL_H_ */
