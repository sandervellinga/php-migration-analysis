/*
 * DBConnection.h
 *
 *  Created on: Aug 6, 2009
 *      Author: S. Vellinga
 */

#ifndef DBCONNECTION_H_
#define DBCONNECTION_H_

#include "/usr/include/mysql++/mysql++.h"
#include <sstream>
#include "FunctionProfile.h"
#include "FunctionCall.h"

typedef unsigned long long ulonglong;

class DBConnection {
private:
	const char* db, *server, *user, *pass;
	mysqlpp::Connection conn;
	bool silent;
public:
	DBConnection(bool silent);
	virtual ~DBConnection();

	int insertFile(std::string filename);
	void insertInclude(int fileid, std::string filename);
	int insertFunctionDeclaration(int fileid, std::string functionname, std::string parameters);
	int insertVariableType(int functionid, std::string variablename, std::string variabletype, int statementNumber);
	int insertVariableAlias(int functionid, std::string variablename, std::string pointsTo, int statementNumber);
	int insertModifiedVariable(int functionid, std::string variablename, std::string property);
	int insertFunctionCall(int functionid, std::string callee, bool insertFunctionCall, std::string invocatedVariable, int statementNumber);
	int insertFunctionCallArgument(int functionid, int functioncallid, std::string argument);

	void insertProfiles(std::vector<FunctionProfile*> functionProfiles);
	void insertMethodCalls(mysqlpp::Query query, std::string callingFunction, std::vector<FunctionCall*> functioncalls);
	void printConnected(bool connection);

	std::string intToString(int number);
};

#endif /* DBCONNECTION_H_ */
