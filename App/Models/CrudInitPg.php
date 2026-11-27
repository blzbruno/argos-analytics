<?php
namespace App\Models;
/*
 * CrudInitPg
 * Camada de persistência para o banco Postgres dedicado ao sistema de tracking
 * (tabela `events`, particionada por mês). Espelha o contrato público de CrudInit
 * (getRows/insert/update/delete), mas com bind real de parâmetros em todos os métodos
 * (sem concatenar valor no SQL) — trata-se de código novo por trás de um endpoint
 * público de ingestão, então segurança extra é preferível à conveniência de
 * concatenação usada na classe MySQL legada.
 *
 * Acrescenta query()/queryOne(), a via sancionada para SQL analítico complexo
 * (CTEs, PERCENTILE_CONT, FILTER) usado no cálculo de funil, que não cabe num
 * query-builder genérico.
 */
use PDO;

class CrudInitPg extends \Core\Model{

    private $db;

    public function __construct(){
        $this->db = static::getPgDB();
    }

    /**
     * Executa um SELECT livre (parametrizado) e retorna todas as linhas.
     * Via sancionada para SQL analítico que não cabe em getRows().
     * @param string $sql
     * @param array $params
     * @return array
     */
    public function query(string $sql, array $params = []): array{
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $query->fetchAll();
    }

    /**
     * Executa um SELECT livre (parametrizado) e retorna a primeira linha (ou null).
     * @param string $sql
     * @param array $params
     * @return array|null
     */
    public function queryOne(string $sql, array $params = []): ?array{
        $query = $this->db->prepare($sql);
        $query->execute($params);
        $row = $query->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Executa um comando livre (parametrizado) sem retorno de linhas (DDL/DML).
     * @param string $sql
     * @param array $params
     * @return bool
     */
    public function execute(string $sql, array $params = []): bool{
        $query = $this->db->prepare($sql);
        return $query->execute($params);
    }

    public function getRows($table, $conditions = array()){
        $data['gotData'] = true;
        $params = [];
        $sql = 'SELECT ';
        $sql_info_records = "SELECT count(".(array_key_exists("group_by",$conditions) ? "DISTINCT $conditions[group_by]" : "*").") as count";
        $sql .= array_key_exists("select",$conditions)?$conditions['select']:'*';
        $sql .= ' FROM '.$table;
        $sql_info_records .= ' FROM '.$table;

        if(array_key_exists("where",$conditions) && !empty($conditions['where'])){
            $sql .= ' WHERE ';
            $sql_info_records .= ' WHERE ';
            $i = 0;
            foreach($conditions['where'] as $key => $value){
                $pre = ($i > 0)?' AND ':'';
                $paramKey = ':w_'.str_replace('.', '_', $key).'_'.$i;
                $sql .= $pre.$key.' = '.$paramKey;
                $sql_info_records .= $pre.$key.' = '.$paramKey;
                $params[$paramKey] = $value;
                $i++;
            }
        }

        //Custom WHERE (SQL direto, sem bind — mesma convenção de CrudInit::getRows para JOINs/condições complexas)
        if(array_key_exists("custom_where_query",$conditions) && !empty($conditions['custom_where_query'])){
            $sql .= " " .$conditions['custom_where_query'];
            $sql_info_records .= " " .$conditions['custom_where_query'];
        }

        if(array_key_exists("group_by",$conditions)){
            $sql .= " GROUP BY $conditions[group_by]";
        }
        if(array_key_exists('having',$conditions)){
            $sql .= " HAVING $conditions[having]";
        }
        if(array_key_exists("order_by",$conditions)){
            $sql .= ' ORDER BY '.$conditions['order_by'];
        }
        if(array_key_exists("start",$conditions) && array_key_exists("limit",$conditions)){
            $sql .= ' LIMIT '.intval($conditions['limit']).' OFFSET '.intval($conditions['start']);
            $limit = $conditions['limit'];
        }elseif(!array_key_exists("start",$conditions) && array_key_exists("limit",$conditions)){
            $sql .= ' LIMIT '.intval($conditions['limit']);
            $limit = $conditions['limit'];
        }
        if(array_key_exists("offset",$conditions)){
            $sql .= ' OFFSET '.intval($conditions['offset']);
            $data['draw'] = 1;
        }

        $query = $this->db->prepare($sql);
        $query->execute($params);

        if(array_key_exists("return_type",$conditions) && $conditions['return_type'] != 'all'){
            switch($conditions['return_type']){
                case 'count':
                    $data['data'] = $query->rowCount();
                    break;
                case 'single':
                    $row = $query->fetch();
                    $data['data'] = $row === false ? null : $row;
                    break;
                default:
                    $data['data'] = '';
            }
        }else{
            $rows = $query->fetchAll();
            if(!empty($rows)){
                $data['data'] = $rows;
            }
        }

        $stmt = $this->db->prepare($sql_info_records);
        $stmt->execute($params);
        $row = $stmt->fetch();

        if(empty($data['data'])){
            $data['data'] = [];
            $data['gotData'] = false;
        }else{
            $total_records = $row['count'];
            $data['recordsTotal'] = intval($total_records);
            $data['recordsFiltered'] = intval($total_records);
            if(array_key_exists("limit",$conditions)){
                $data['total_pages'] = intval(ceil($total_records / $limit));
            }
        }

        return $data;
    }

    /**
     * Insere um registro. Usa RETURNING id (idiomático em Postgres e sem ambiguidade
     * com a PK composta (id, created) exigida pelo particionamento de `events`).
     */
    public function insert($table,$data){
        if(!empty($data) && is_array($data)){
            if(!array_key_exists('created',$data)){
                $data['created'] = date("Y-m-d H:i:s");
            }
            $columnString = implode(',', array_keys($data));
            $valueString = ':'.implode(',:', array_keys($data));
            $sql = "INSERT INTO ".$table." (".$columnString.") VALUES (".$valueString.") RETURNING id";
            $query = $this->db->prepare($sql);
            foreach($data as $key=>$val){
                $query->bindValue(':'.$key, $val);
            }
            $insert = $query->execute();
            if(!$insert){
                return false;
            }
            $row = $query->fetch();
            return $row['id'] ?? false;
        }
        return false;
    }

    public function update($table,$data,$conditions){
        if(!empty($data) && is_array($data)){
            if(!array_key_exists('modified',$data)){
                $data['modified'] = date("Y-m-d H:i:s");
            }
            $params = [];
            $colvalSet = '';
            $i = 0;
            foreach($data as $key=>$val){
                $pre = ($i > 0)?', ':'';
                $paramKey = ':s_'.$key;
                $colvalSet .= $pre.$key.' = '.$paramKey;
                $params[$paramKey] = $val;
                $i++;
            }

            $whereSql = '';
            if(!empty($conditions) && is_array($conditions)){
                $whereSql .= ' WHERE ';
                $i = 0;
                foreach($conditions as $key => $value){
                    $pre = ($i > 0)?' AND ':'';
                    $paramKey = ':c_'.$key;
                    $whereSql .= $pre.$key.' = '.$paramKey;
                    $params[$paramKey] = $value;
                    $i++;
                }
            }

            $sql = "UPDATE ".$table." SET ".$colvalSet.$whereSql;
            $query = $this->db->prepare($sql);
            $update = $query->execute($params);
            return $update?true:false;
        }
        return false;
    }

    public function delete($table,$conditions){
        $params = [];
        $whereSql = '';
        if(!empty($conditions) && is_array($conditions)){
            $whereSql .= ' WHERE ';
            $i = 0;
            foreach($conditions as $key => $value){
                $pre = ($i > 0)?' AND ':'';
                $paramKey = ':c_'.$key;
                $whereSql .= $pre.$key.' = '.$paramKey;
                $params[$paramKey] = $value;
                $i++;
            }
        }
        $sql = "DELETE FROM ".$table.$whereSql;
        $query = $this->db->prepare($sql);
        $delete = $query->execute($params);
        return $delete ? $query->rowCount() : false;
    }
}
