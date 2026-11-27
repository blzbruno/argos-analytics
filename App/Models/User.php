<?php

namespace App\Models;

/**
 * Panel users (table `accounts`): listing, profile edition and deactivation.
 * Authentication lives in App\Models\Account.
 */
class User extends CrudInit
{
    /** Account levels accepted by the panel. */
    public const LEVELS = ['admin', 'cliente'];

    /**
     * Select2 list of enabled users.
     * @param string $query
     * @param int $offset
     * @param int $limit
     * @return array
     */
    public function simpleList(string $query = "", int $offset = 0, int $limit = 30)
    {
        $conditions['return_type'] = 'all';
        $conditions['limit'] = $limit;
        $conditions['offset'] = $offset;
        $conditions['order_by'] = 'account_id DESC';
        $conditions['select'] = 'account_id, account_id AS id, account_name, account_name AS text, account_username, account_phone, DATE_FORMAT(created,"%d/%m/%Y às %H:%i:%s") AS created, DATE_FORMAT(modified,"%d/%m/%Y às %H:%i:%s") AS modified';
        $conditions['custom_where_query'] = "WHERE (account_name LIKE :q_name OR account_username LIKE :q_user) AND account_enabled = 1";
        $conditions['params'] = ['q_name' => "%{$query}%", 'q_user' => "%{$query}%"];
        return $this->getRows('accounts', $conditions);
    }

    /**
     * DataTables list of enabled users.
     * @param string $search
     * @param string|false $dateInicio Y-m-d
     * @param string|false $dateFim Y-m-d
     * @param int $offset
     * @param int $limit
     * @return array
     */
    public function list($search = "", $dateInicio = false, $dateFim = false, int $offset = 0, int $limit = 30)
    {
        $params = [
            's_name' => "%{$search}%",
            's_user' => "%{$search}%",
            's_phone' => "%{$search}%",
        ];
        $dateWhere = "";
        if (!empty($dateInicio) && !empty($dateFim)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateInicio) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFim)) {
            $dateWhere = " AND created BETWEEN :date_start AND :date_end";
            $params['date_start'] = "$dateInicio 00:00:00";
            $params['date_end'] = "$dateFim 23:59:59";
        }

        $conditions['custom_where_query'] = "WHERE (account_name LIKE :s_name OR account_username LIKE :s_user OR account_phone LIKE :s_phone){$dateWhere} AND account_enabled = 1";
        $conditions['params'] = $params;
        $conditions['return_type'] = 'all';
        $conditions['limit'] = $limit;
        $conditions['offset'] = $offset;
        $conditions['order_by'] = 'account_id DESC';
        $conditions['select'] = 'account_id, account_name, account_phone, account_username, account_level, DATE_FORMAT(created,"%d/%m/%Y às %H:%i:%s") AS created, DATE_FORMAT(modified,"%d/%m/%Y às %H:%i:%s") AS modified';

        return $this->getRows("accounts", $conditions);
    }

    /**
     * Enabled user by id, or false.
     * @param int|string $account_id
     * @return array|false
     */
    public function getUserByID($account_id)
    {
        $conditions['where'] = ['account_id' => (int) $account_id, 'account_enabled' => 1];
        $response = $this->getRows('accounts', $conditions);
        return $response['gotData'] ? $response['data'][0] : false;
    }

    /**
     * Updates a user's profile (name, e-mail, phone, password and, for admins, level).
     *
     * @param array $data raw input (account_name, account_username, account_phone, password, cpassword, account_level)
     * @param int $account_id target account
     * @param bool $actorIsAdmin whether the logged-in user is an admin (only admins may change levels)
     * @return array
     */
    public function edit(array $data, int $account_id, bool $actorIsAdmin = false)
    {
        $accountApi = new Account();
        $response['status'] = 'error';

        $user = $this->getUserByID($account_id);
        if (!$user) {
            $response['status-message'] = 'Usuário não encontrado.';
            return $response;
        }

        $name = trim((string) ($data['account_name'] ?? ''));
        $username = trim((string) ($data['account_username'] ?? ''));
        $phone = trim(preg_replace('/[^0-9+()\- ]/', '', (string) ($data['account_phone'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $cpassword = (string) ($data['cpassword'] ?? '');

        if ($name === '' || $username === '') {
            $response['status-message'] = 'Preencha todos os campos.';
            return $response;
        }

        if (!$accountApi->isEmailValid($username)) {
            $response['status-message'] = 'Digite um email válido.';
            return $response;
        }

        $idFromName = $accountApi->getIdFromName($username);
        if (!is_null($idFromName) && ($idFromName != $account_id)) {
            $response['status-message'] = 'Email já cadastrado';
            return $response;
        }

        $update = [
            'account_name' => $name,
            'account_username' => $username,
            'account_phone' => $phone,
        ];

        if ($password !== '' || $cpassword !== '') {
            if (!$accountApi->isCPasswdValid($password, $cpassword)) {
                $response['status-message'] = 'Senhas não coincidem';
                return $response;
            }
            if (!$accountApi->isPasswdValid($password)) {
                $response['status-message'] = 'Senha inválida, é necessário ter pelo menos 8 caracteres.';
                return $response;
            }
            $update['account_passwd'] = password_hash($password, PASSWORD_DEFAULT);
        }

        if ($actorIsAdmin && isset($data['account_level'])) {
            if (!in_array($data['account_level'], self::LEVELS, true)) {
                $response['status-message'] = 'Nível de usuário inválido';
                return $response;
            }
            $update['account_level'] = $data['account_level'];
        }

        if ($this->update('accounts', $update, ['account_id' => $account_id])) {
            $response['status'] = 'success';
            $response['status-message'] = 'O Usuário foi atualizado com sucesso!';
        } else {
            $response['status-message'] = 'Ocorreu um erro na atualização, tente novamente.';
        }
        return $response;
    }

    /**
     * Soft-deletes a user (account_enabled = 0).
     * @param int $account_id
     * @return array
     */
    public function disable(int $account_id)
    {
        $response['status'] = 'error';
        $response['status-message'] = 'O usuário não existe, ou já foi deletado';

        if ($account_id < 1) {
            return $response;
        }

        if ($this->update('accounts', ['account_enabled' => '0'], ['account_id' => $account_id])) {
            $response['status'] = 'success';
            $response['status-message'] = 'O usuário foi deletado com sucesso!';
        }
        return $response;
    }
}
