/*
 * DBConnection.cpp
 *
 *  Created on: Aug 6, 2009
 *      Author: S. Vellinga
 */

#include "DBConnection.h"

/**
 * Constructor
 *
 * Sets up the database connection
 */
DBConnection::DBConnection(bool silent) {
    // Set database access parameters
	this->silent = silent;
    this->db = "phpanalysis_extended";
    
    //this->server = "192.168.233.1";
    //this->server = "10.0.0.52";
    this->server = "192.168.1.107";
    
    this->user = "analysisusr";
    this->pass = "#myanalysis01";

	bool connected = conn.connect(this->db, this->server, "test", "test");
	this->printConnected(connected);
}

/**
 * Destructor
 *
 * Close the database connection
 */
DBConnection::~DBConnection() {
	conn.disconnect();
}

/**
 * printConnected
 *
 * Prints if the database connection was succesfully made
 */
void DBConnection::printConnected(bool connection)
{
	if (connection) {
		if (!silent) {
			std::cout << "Database connection succesfull..." << std::endl;
		}
	} else {
		std::cout << "Database connection failed..." << std::endl;
	}
}

/**
 * insertFile
 *
 * Inserts the filename
 */
int DBConnection::insertFile(std::string filename)
{
	int id = 0;
	mysqlpp::Query query = conn.query();

	query << "INSERT INTO files(file_name) VALUES (" << mysqlpp::quote_only << filename << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

 		if (!silent) {
			std::cout << "inserted file '" << filename << "' with id: " <<  id << std::endl;
		}
	}

	return id;
}

/**
 * insertInclude
 *
 * Inserts a include for the currentfile
 */
void DBConnection::insertInclude(int fileid, std::string filename)
{
	mysqlpp::Query query = conn.query();

	query << "INSERT INTO includes (file_id, file_name) VALUES (" << fileid << "," << mysqlpp::quote_only << filename << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		int id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in file " << fileid << ": inserted include to " << mysqlpp::quote_only << filename << "with id: " << id << std::endl;
		}
	}

}

/**
 * insertFunctionDeclaration
 *
 * Inserts the file id, functionname and parameters
 */
int DBConnection::insertFunctionDeclaration(int fileid, std::string functionname, std::string parameters)
{
	int id = 0;
	mysqlpp::Query query = conn.query();

	query << "INSERT INTO functions (file_id, function_name, parameters) VALUES (" << fileid << "," << mysqlpp::quote_only << functionname << ", " << mysqlpp::quote_only << parameters << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in file " << fileid << ": inserted function declaration " << functionname << "(" << parameters << ")" << " with id: " << id << std::endl;
		}
	}

	return id;
}

/**
 * insertVariableType
 *
 * Inserts the declaration of a object, insert the variable name and the classname
 */
int DBConnection::insertVariableType(int functionid, std::string variablename, std::string variabletype, int statementNumber)
{
	int id = 0;

	mysqlpp::Query query = conn.query();

	std::string variableNameWithFunctionId = intToString(functionid) + variablename;

	query << "INSERT INTO variable_types (variable_name, variable_type, statement_number) VALUES (" << mysqlpp::quote_only << variableNameWithFunctionId << ", " << mysqlpp::quote_only << variabletype << ", " << statementNumber << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in function " << functionid << ": inserted variable declaration " << variableNameWithFunctionId << " with type: " << variabletype << std::endl;
		}
	}

	return id;
}

/**
 * insertVariableAlias
 *
 * Inserts an alias when a variable is reassigned to another variable
 */
int DBConnection::insertVariableAlias(int functionid, std::string variablename, std::string pointsTo, int statementNumber)
{
	int id = 0;

	mysqlpp::Query query = conn.query();

	std::string variableNameWithFunctionId = intToString(functionid) + variablename;
	std::string pointsToWithFunctionId = intToString(functionid) + pointsTo;

	query << "INSERT INTO aliases (variable_name, points_to, statement_number, inverted) VALUES (" << mysqlpp::quote_only << variableNameWithFunctionId << ", " << mysqlpp::quote_only << pointsToWithFunctionId << ", " << statementNumber << ", " << false << ")";
	mysqlpp::SimpleResult querySucceeded1 = query.execute();

	// aliases count both ways (if b = a then also a = b)
	query << "INSERT INTO aliases (variable_name, points_to, statement_number, inverted) VALUES (" << mysqlpp::quote_only << pointsToWithFunctionId << ", " << mysqlpp::quote_only << variableNameWithFunctionId << ", " << statementNumber << ", " << true << ")";
	mysqlpp::SimpleResult querySucceeded2 = query.execute();
	if (!querySucceeded1 || !querySucceeded2) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in function " << functionid << ": inserted alias " << variableNameWithFunctionId << " which points to " << pointsToWithFunctionId << std::endl;
		}
	}

	return id;
}

/**
 * insertModifiedVariable
 *
 * Inserts object variables that are modified in a function.
 * The current functionid, the variablename and the property that is modified is saved.
 */
int DBConnection::insertModifiedVariable(int functionid, std::string variablename, std::string property)
{
	int id = 0;

	mysqlpp::Query query = conn.query();

	// Include the functionid
	std::string variableNameWithFunctionId;
	if (variablename != "this") {
		variableNameWithFunctionId = intToString(functionid) + variablename;
	} else {
		variableNameWithFunctionId = variablename;
	}

	query << "INSERT INTO modified_variables (function_id, variable_name, property) VALUES (" << functionid << "," << mysqlpp::quote_only << variableNameWithFunctionId << ", " << mysqlpp::quote_only << property << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in function " << functionid << ": inserted modified variable " << variableNameWithFunctionId << " with property " << property << std::endl;
		}
	}

	return id;
}

/**
 * insertFunctionCall
 *
 * Inserts a function call that is made in some function.
 * The current functionid, the called function and optional the invocated variable is saved.
 */
int DBConnection::insertFunctionCall(int functionid, std::string callee, bool fullCalleeName, std::string invocatedVariable, int statementNumber)
{
	int id = 0;

	mysqlpp::Query query = conn.query();

	// When the function call is a method invocation on some object, include the functionid
	std::string invocatedVariableWithFunctionId;
	if (invocatedVariable != "this" && invocatedVariable != "") {
		invocatedVariableWithFunctionId = intToString(functionid) + invocatedVariable;
	} else {
		invocatedVariableWithFunctionId = invocatedVariable;
	}

	query << "INSERT INTO function_calls (caller_id, callee_name, full_callee_name, invocated_variable, statement_number) VALUES (" << functionid << "," << mysqlpp::quote_only << callee << ", " << fullCalleeName << ", "<< mysqlpp::quote_only << invocatedVariableWithFunctionId << ", " << statementNumber << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in function " << functionid << ": inserted call to " << callee << " optional invocated variable: " << invocatedVariableWithFunctionId << std::endl;
		}
	}

	return id;
}

/**
 * insertFunctionCallArgument
 *
 * Inserts a argument for some functioncall.
 * The current functioncall id and argument name is saved.
 *
 */
int DBConnection::insertFunctionCallArgument(int functionid, int functioncallid, std::string argument)
{
	int id = 0;

	mysqlpp::Query query = conn.query();

	// When the call argument is a object, include the functionid
	std::string argumentWithFunctionId;
	if (argument != "int" && argument != "real" && argument != "string" && argument != "bool" && argument != "null" && argument != "unknown") {
		argumentWithFunctionId = intToString(functionid) + argument;
	} else {
		argumentWithFunctionId = argument;
	}

	query << "INSERT INTO functioncall_arguments (functioncall_id, argument) VALUES (" << functioncallid << "," << mysqlpp::quote_only << argumentWithFunctionId << ")";
	mysqlpp::SimpleResult querySucceeded = query.execute();
	if (!querySucceeded) {
		std::cout << "query failed" << std::endl;
		std::cout << query.error() << std::endl;
	} else {
		id = static_cast<int>(query.insert_id()); // query.insert_id() returns a ulonglong

		if (!silent) {
			std::cout << "in function call " << functioncallid << ": inserted argument " << argumentWithFunctionId << std::endl;
		}
	}

	return id;
}

/**
 * intToString
 *
 * Method to convert an integer to string
 * Allows us to concat function ids to variable names
 */
std::string DBConnection::intToString(int number)
{
	std::stringstream s;
	s << number;
	return s.str();
}
