<?php
namespace App\Models;

use PDO;

/**
 * CrudInit
 *
 * Thin persistence layer over PDO (MySQL/MariaDB) used by every model for getRows / insert /
 * update / delete. All values are sent to the database as bound parameters; only identifiers
 * (table and column names) and developer-written SQL fragments (select, custom_where_query,
 * group_by, having, order_by) are placed in the query text.
 *
 * getRows() conditions:
 *  - select             string   Columns to select (default "*").
 *  - where              array    column => value, combined with AND, compared with "=".
 *  - custom_where_query string   Raw SQL appended after the table (JOINs, WHERE, OR...). Never
 *                                interpolate request data here: use named placeholders and pass
 *                                the values in "params".
 *  - params             array    Named placeholders used by custom_where_query, e.g.
 *                                ['email' => $email] for ":email".
 *  - group_by, having, order_by  string   Raw SQL fragments.
 *  - start, limit, offset        int      Pagination.
 *  - return_type        string   "all" (default), "single" or "count".
 *
 * Returns ['gotData' => bool, 'data' => array, 'recordsTotal' => int, ...].
 */
class CrudInit extends \Core\Model{

    private $db;

    public function __construct(){
        $this->db = static::getDB();
    }

    /**
     * Ensures a table/column identifier only contains safe characters (letters, digits,
     * underscore and the dot used in "table.column").
     * @param string $identifier
     * @return string
     */
    private function assertIdentifier(string $identifier): string{
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $identifier)){
            throw new \InvalidArgumentException("Invalid SQL identifier: $identifier");
        }
        return $identifier;
    }

    /**
     * Builds "col1 = :w0 AND col2 = :w1" and fills $params with the bound values.
     * @param array $conditions column => value
     * @param array $params bound parameters (by reference)
     * @param string $prefix placeholder prefix
     * @return string
     */
    private function buildEqualsClause(array $conditions, array &$params, string $prefix): string{
        $parts = [];
        $i = 0;
        foreach($conditions as $key => $value){
            $placeholder = $prefix . $i;
            if($value === null){
                $parts[] = $this->assertIdentifier($key) . ' IS NULL';
            }else{
                $parts[] = $this->assertIdentifier($key) . ' = :' . $placeholder;
                $params[$placeholder] = $value;
            }
            $i++;
        }
        return implode(' AND ', $parts);
    }

    /**
     * Returns rows from the database based on the conditions.
     * @param string $table name of the table
     * @param array $conditions see class docblock
     * @return array
     */
    public function getRows($table, $conditions = array()){
        $data['gotData'] = true;
        $params = $conditions['params'] ?? [];

        $countExpr = array_key_exists("group_by", $conditions) ? "DISTINCT {$conditions['group_by']}" : "*";
        $from = ' FROM ' . $table;

        $where = '';
        if(!empty($conditions['where']) && is_array($conditions['where'])){
            $where = ' WHERE ' . $this->buildEqualsClause($conditions['where'], $params, '__w');
        }
        if(!empty($conditions['custom_where_query'])){
            $where .= ' ' . $conditions['custom_where_query'];
        }

        $sql = 'SELECT ' . ($conditions['select'] ?? '*') . $from . $where;
        $sql_info_records = "SELECT count($countExpr) as count" . $from . $where;

        if(array_key_exists("group_by", $conditions)){
            $sql .= " GROUP BY {$conditions['group_by']}";
        }
        if(array_key_exists('having', $conditions)){
            $sql .= " HAVING {$conditions['having']}";
        }
        if(array_key_exists("order_by", $conditions)){
            $sql .= ' ORDER BY ' . $conditions['order_by'];
        }

        $limit = null;
        if(array_key_exists("limit", $conditions)){
            $limit = max(0, (int) $conditions['limit']);
            if(array_key_exists("start", $conditions)){
                $sql .= ' LIMIT ' . max(0, (int) $conditions['start']) . ',' . $limit;
            }else{
                $sql .= ' LIMIT ' . $limit;
            }
        }

        if(array_key_exists("offset", $conditions)){
            $sql .= ' OFFSET ' . max(0, (int) $conditions['offset']);
            $data['draw'] = 1;
        }

        $query = $this->db->prepare($sql);
        $query->execute($params);

        if(array_key_exists("return_type", $conditions) && $conditions['return_type'] != 'all'){
            switch($conditions['return_type']){
                case 'count':
                    $data['data'] = $query->rowCount();
                    break;
                case 'single':
                    $data['data'] = $query->fetch(PDO::FETCH_ASSOC);
                    break;
                default:
                    $data['data'] = '';
            }
        }else{
            if($query->rowCount() > 0){
                $data['data'] = $query->fetchAll();
            }
        }

        if(empty($data['data'])){
            $data['data'] = [];
            $data['gotData'] = false;
        }else{
            $stmt = $this->db->prepare($sql_info_records);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_records = (int) $row['count'];
            $data['recordsTotal'] = $total_records;
            $data['recordsFiltered'] = $total_records;
            if($limit){
                $data['total_pages'] = intval(ceil($total_records / $limit));
            }
        }

        return $data;
    }

    /**
     * Insert data into the database.
     * @param string $table name of the table
     * @param array $data column => value
     * @return string|false last inserted id
     */
    public function insert($table, $data){
        if(empty($data) || !is_array($data)){
            return false;
        }
        if(!array_key_exists('created', $data)){
            $data['created'] = date("Y-m-d H:i:s");
        }
        if(!array_key_exists('modified', $data)){
            $data['modified'] = date("Y-m-d H:i:s");
        }

        $columns = [];
        $placeholders = [];
        $params = [];
        $i = 0;
        foreach($data as $key => $val){
            $columns[] = $this->assertIdentifier($key);
            $placeholders[] = ':v' . $i;
            $params['v' . $i] = $val;
            $i++;
        }

        $sql = "INSERT INTO " . $table . " (" . implode(',', $columns) . ") VALUES (" . implode(',', $placeholders) . ")";
        $query = $this->db->prepare($sql);
        $insert = $query->execute($params);
        return $insert ? $this->db->lastInsertId() : false;
    }

    /**
     * Update data into the database.
     * Values loosely equal to NULL ("", null, false) are written as NULL.
     * @param string $table name of the table
     * @param array $data column => value
     * @param array $conditions column => value (AND, "=")
     * @return bool
     */
    public function update($table, $data, $conditions){
        if(empty($data) || !is_array($data)){
            return false;
        }
        if(!array_key_exists('modified', $data)){
            $data['modified'] = date("Y-m-d H:i:s");
        }

        $sets = [];
        $params = [];
        $i = 0;
        foreach($data as $key => $val){
            if($val == NULL){
                $sets[] = $this->assertIdentifier($key) . " = NULL";
            }else{
                $sets[] = $this->assertIdentifier($key) . " = :s" . $i;
                $params['s' . $i] = $val;
            }
            $i++;
        }

        $whereSql = '';
        if(!empty($conditions) && is_array($conditions)){
            $whereSql = ' WHERE ' . $this->buildEqualsClause($conditions, $params, '__w');
        }

        $sql = "UPDATE " . $table . " SET " . implode(', ', $sets) . $whereSql;
        $query = $this->db->prepare($sql);
        return $query->execute($params) ? true : false;
    }

    /**
     * Delete data from the database.
     * @param string $table name of the table
     * @param array $conditions column => value (AND, "="); required
     * @return int|false number of deleted rows
     */
    public function delete($table, $conditions){
        if(empty($conditions) || !is_array($conditions)){
            throw new \InvalidArgumentException('delete() requires at least one condition');
        }
        $params = [];
        $sql = "DELETE FROM " . $table . ' WHERE ' . $this->buildEqualsClause($conditions, $params, '__w');
        $query = $this->db->prepare($sql);
        $query->execute($params);
        $deleted = $query->rowCount();
        return $deleted ? $deleted : false;
    }
}
