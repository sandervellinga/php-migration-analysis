#include "/usr/local/phc/php5/include/phc/AST_visitor.h"
#include "/usr/local/phc/php5/include/phc/pass_manager/Plugin_pass.h"
#include "FunctionProfile.h"
#include "FunctionCall.h"
#include "DBConnection.h"
#include <map>

using namespace AST;

class FunctionProfiler : public Visitor
{
private:
	bool inFunction;
	bool show_debug_information;

	// Keep record of the files that are included
	// We will need this to solve the alliasing problem and
	// to figure out where each function call points to
	std::vector<std::string> includes;

	std::string filename;
	int fileid;
	std::string classname;
	std::string classextends;
	int functionid;
	std::string currentFunction;
	int statementNumber;

	std::vector<FunctionProfile*> functionProfiles;
	FunctionProfile* functionProfile;

	DBConnection* dbconn;

public:
	/**
	 * constructor
	 *
	 * Used to initialize properties
	 */
   FunctionProfiler(std::string option)
   {
	   // configure
	   classname = "";
	   classextends = "";
	   filename = "";
	   inFunction = false;
	   show_debug_information = false;

	   // extra options
//	   if (option == "debug") {
//		   show_debug_information = true;
//	   }
   }

   /**
    * pre_php_script
    *
    * (1) Set the filename  - Needed to get the most unique functionname and is used as referene for the includes
    */
   void pre_php_script(PHP_script* in)
   {
		IR::Node* node = dynamic_cast<IR::Node*>(in);
		string* file = node->get_filename();

		if (file->length() > 0) {
			string name (*file, 1, file->length());
			filename = name;

			bool silent = true;
			dbconn = new DBConnection(silent);

			fileid = dbconn->insertFile(filename);
		} else {
//			std::cout << "WARNING EMPTY FILENAME" << std::endl;
		}
   }

   /**
    * post_php_script
    *
    * (1) Save the collected data to a mysql database
    * (2) Show debug information (optional)
    */
	void post_php_script(PHP_script* in)
	{
		if (filename != "") {
			// insert includes
			for (int i = 0; i < includes.size(); i++) {
				dbconn->insertInclude(fileid, includes[i]);
			}
		}
	}

	/**
	 * pre_class_def
	 *
	 * (1) Set the class name - Needed to get the most unique functionname
	 */
	void pre_class_def(Class_def* in)
	{
		std::string* className = in->class_name->get_value_as_string();
		classname =  *className;

		if (in->extends != 0) {
			std::string* classExtends = in->extends->get_value_as_string();
			classextends = *classExtends;
		}
	}

	/**
	 * post_class_def
	 *
	 * (1) Reset the classname - Now we know we're not in a class anymore
	 */
	void post_class_def(Class_def* in)
	{
		classname = "";
		classextends = "";
	}

	/**
	 * pre_method
	 *
	 * (1) Set the functionname - by also using the filename and the classname (optional) we get a unique name
	 * (2) Create new functionprofile
	 */
	void pre_method(Method* in)
	{
		string* methodName = in->signature->method_name->get_value_as_string();

		currentFunction = filename + ":" + classname + "+" + *methodName;

		statementNumber = 0;
		std::string parameters = "";

		Formal_parameter_list* formal_parameters = in->signature->formal_parameters;
		for (int i = 0; i < formal_parameters->size(); i++) {
			Formal_parameter* formal_parameter = formal_parameters->at(i);
			std::string* variable_name = formal_parameter->var->variable_name->get_value_as_string();

			// Add the parameter
			if (parameters.size() > 0) {
				parameters += ",";
			}
			parameters += *variable_name;
		}

		functionid = dbconn->insertFunctionDeclaration(fileid, currentFunction, parameters);
		inFunction = true;
	}

	/**
	 * post_method
	 *
	 * (1) Reset the functionname - Now we know we're not in a method anymore
	 * (2) Add the collected data for the current function to the functionlist
	 */
	void post_method(Method* in)
	{
		currentFunction = "";
		inFunction = false;
	}

	/**
	 * post_return
	 *
	 * Gets the function return types
	 */
	void post_return(Return* in)
	{
//		std::cout << "RETURN CLASSID IS " << in->expr->classid() << std::endl;
	}

	/**
	 * skipFunctionCall
	 *
	 * Determines which functioncalls will be skipped
	 *
	 */
	bool skipFunctionCall(std::string methodName)
	{
		bool skipFunctionCall = false;

		if (methodName == "_") {
			skipFunctionCall = true;
		}

		return skipFunctionCall;
	}

	/**
	 * post_method_invocation
	 *
	 * (1) Keep record of include/require statements
	 * (2)
	 */
	void post_method_invocation(Method_invocation* in)
	{
		// get methodname but check for reflection
		string methodName = "";
		if (in->method_name->classid() != 44) {
			METHOD_NAME* method_name = dynamic_cast<METHOD_NAME*>(in->method_name);
			methodName = *method_name->get_value_as_string();
		} else {
			Reflection* reflection = dynamic_cast<Reflection*>(in->method_name);
			Variable* function_variable = dynamic_cast<Variable*>(reflection->expr);
			VARIABLE_NAME* function_variable_name = dynamic_cast<VARIABLE_NAME*>(function_variable->variable_name);

			std::string* method_name = function_variable_name->get_value_as_string();
			methodName = "reflection::" + *method_name;
		}

		// INCLUDES
		if (methodName == "require_once" || methodName == "include_once" || methodName == "require" || methodName == "include") {
			Actual_parameter_list* param_list = in->actual_parameters;
			for (int i = 0; i < param_list->size(); i++) {
				Actual_parameter* actual_parameter = param_list->at(i);

				// If the parameter is a string
				if (actual_parameter->expr->classid() == 60) {
					STRING* parameter_name = dynamic_cast<STRING*>(actual_parameter->expr);
					string* parameterName = parameter_name->get_value_as_string();
					includes.push_back(*parameterName);
				}
			}
		// FUNCTION CALLS
		} else if (inFunction && !skipFunctionCall(methodName)) {
			bool fullCalleeName = false;
			std::string invocatedVariable = "";
			Target* target = in->target;
			// target is a variable
			if (target != 0 && target->classid() == 43) {
				Variable* targetVariable = dynamic_cast<Variable*>(in->target);
				VARIABLE_NAME* target_name = dynamic_cast<VARIABLE_NAME*>(targetVariable->variable_name);

				string* targetName = target_name->get_value_as_string();
				if (*targetName == "this" && classextends == "") {
					methodName = filename + ":" + classname + "+" + methodName;
					fullCalleeName = true;
				}

				invocatedVariable = *targetName;
			}

			// Call to parent class is UNSUPPORTED atm
			// Make sure the target is not a class
			// like parent::getGrid();
			if (target == 0 || (target != 0 && target->classid() != 53)) {
				// Add the function call
				statementNumber++;
				int functionCallId = dbconn->insertFunctionCall(functionid, methodName, fullCalleeName, invocatedVariable, statementNumber);

				// Add the arguments
				Actual_parameter_list* param_list = in->actual_parameters;
				for (int i = 0; i < param_list->size(); i++) {
					Actual_parameter* actual_parameter = param_list->at(i);

					std::string argument;
					// If the argument is a variable get the name so we can get the type later
					if (actual_parameter->expr->classid() == 43) {
						Variable* variable = dynamic_cast<Variable*>(actual_parameter->expr);
						VARIABLE_NAME* variable_name = dynamic_cast<VARIABLE_NAME*>(variable->variable_name);
						string* variableName = variable_name->get_value_as_string();
						argument = *variableName;
					} else {
						// if the argument isn't a variable we only want its type
						switch (actual_parameter->expr->classid()) {
						case 58:
							argument = "int";
							break;
						case 59:
							argument = "real";
							break;
						case 60:
							argument = "string";
							break;
						case 61:
							argument = "bool";
							break;
						case 62:
							argument = "null";
							break;
						default:
							argument = "unknown";
						}
					}
					dbconn->insertFunctionCallArgument(functionid, functionCallId, argument);
				}
			}
		}
	}

	/**
	 * post_assignment
	 *
	 * Triggered on assignment like $foo = $bar; or $foo = new Bar();
	 *
	 * Here we keep record of three things:
	 * (1) What new variables are introduced from objects. Save the variable name and type.
	 * (2) What variables are modified, save the functionid, the variablename and the modified property.
	 * (3) What aliases are created, save the new variable new and to what variable it points to.
	 */
	void post_assignment(Assignment* in)
	{
		if (inFunction) {
			std::string leftSideVar = "";
			// Get the leftside variable name but first check for reflection
			if (in->variable->variable_name->classid() != 44) {
				VARIABLE_NAME* leftSideVariable = dynamic_cast<VARIABLE_NAME*>(in->variable->variable_name);
				std::string* leftSideVariableName = leftSideVariable->get_value_as_string();
				leftSideVar = *leftSideVariableName;
			} else {
				Reflection* reflection = dynamic_cast<Reflection*>(in->variable->variable_name);
				Variable* variable = dynamic_cast<Variable*>(reflection->expr);
				VARIABLE_NAME* leftSideVariable = dynamic_cast<VARIABLE_NAME*>(variable->variable_name);

				std::string* leftSideVariableName = leftSideVariable->get_value_as_string();
				leftSideVar = "reflection::" + *leftSideVariableName;
			}

			// What variables are modified by the current function
			Target* target = in->variable->target;
			if (target != 0) {
				Variable* targetVariable = dynamic_cast<Variable*>(in->variable->target);
				VARIABLE_NAME* target_name = dynamic_cast<VARIABLE_NAME*>(targetVariable->variable_name);
				string* targetName = target_name->get_value_as_string();

				dbconn->insertModifiedVariable(functionid, *targetName, leftSideVar);
			}

			if (in->expr->classid() == 43) { // Variable assignment (alias)
				Variable* variable = dynamic_cast<Variable*>(in->expr);
				VARIABLE_NAME* variable_name = dynamic_cast<VARIABLE_NAME*>(variable->variable_name);
				string* variableName = variable_name->get_value_as_string();

				statementNumber++;
				dbconn->insertVariableAlias(functionid, leftSideVar, *variableName, statementNumber);
			} else if (in->expr->classid() == 51) { // New object assignment
				// Get the new variable type check for reflection first
				std::string newObjectType = "";
				New* newexpr = dynamic_cast<New*>(in->expr);
				if (newexpr->class_name->classid() != 44) {
					CLASS_NAME* classname = dynamic_cast<CLASS_NAME*>(newexpr->class_name);
					newObjectType = *classname->get_value_as_string();
				} else {
					Reflection* reflection = dynamic_cast<Reflection*>(newexpr->class_name);
					Variable* class_type  = dynamic_cast<Variable*>(reflection->expr);
					VARIABLE_NAME* class_type_variable = dynamic_cast<VARIABLE_NAME*>(class_type->variable_name);

					std::string* className = class_type_variable->get_value_as_string();
					newObjectType = "reflection::" + *className;
				}
				statementNumber++;
				dbconn->insertVariableType(functionid, leftSideVar, newObjectType, statementNumber);
			} else if (in->expr->classid() == 49) {
				statementNumber++;
				dbconn->insertVariableType(functionid, leftSideVar, "phpMethodInvocation", statementNumber);
			}
			/*
			else {
				std::string type;
				switch (in->expr->classid()) {
				case 49:
					type = "method_invocation";
					break;
				case 58:
					type = "int";
					break;
				case 59:
					type = "real";
					break;
				case 60:
					type = "string";
					break;
				case 61:
					type = "bool";
					break;
				case 62:
					type = "null";
					break;
				default:
					type = "unknown";
				}

				dbconn->insertVariableType(functionid, *leftSideVariableName, type);
			}
			*/
		}
	}
};

extern "C" void load (Pass_manager* pm, Plugin_pass* pass)
{
	pm->add_after_named_pass (pass, new String ("ast"));
}

extern "C" void run_ast (PHP_script* in, Pass_manager* pm, String* option)
{
	FunctionProfiler* profiler = new FunctionProfiler(*option);
	in->visit(profiler);
}
