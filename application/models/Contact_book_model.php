<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Contact_book_model extends App_Model
{
    public function __construct()
    {
        parent::__construct();
    }

    public function get_lists()
    {
        $this->db->select('*');
        $this->db->from(db_prefix() . 'contact_book');
        return $this->db->get()->result_array();
    }


    public function get($id)
    {
         log_message('error', $id);
        $this->db->select('*');
        $this->db->where('id', $id);
        $this->db->from(db_prefix() . 'contact_book');
        return $this->db->get()->row_array();
    }

    public function insert($data)
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['created_by'] = get_staff_user_id();
        $this->db->insert(db_prefix() . 'contact_book', $data);
        $id = $this->db->insert_id();
        if ($id) {
            log_activity('Contact Book New Record Created [ID: ' . $id . ']');
            return $id;
        }
        return false;
    }

    public function update($id, $data)
    {
        $table = db_prefix() . 'contact_book';
        $this->db->where('id', (int) $id);
        $this->db->update($table, $data);
        if ($this->db->affected_rows() > 0) {
            log_activity('Contact Book Record Update [ID: ' . $id . ']');
            return true;
        }
        return false;
    }

    public function delete($id)
    {
        $this->db->where('id', $id);
        $this->db->delete(db_prefix() . 'contact_book');
        if ($this->db->affected_rows() > 0) {
            log_activity('Contact Book Record Deleted [ID: ' . $id . ']');
            return true;
        }
        return false;
    }

    public function add_attachment($data)
    {
        $this->db->insert('contact_book_attachments', $data);
        return $this->db->insert_id();
    }

    public function get_attachment($id)
    {
        $this->db->where('id', $id);
        return $this->db->get('contact_book_attachments')->row();
    }

    public function update_attachment($id, $data)
    {
        $this->db->where('id', $id);
        return $this->db->update('contact_book_attachments', $data);
    }

    public function delete_attachment($id)
    {
        $this->db->where('id', $id);
        return $this->db->delete('contact_book_attachments');
    }

    public function get_contact_attachments($contactId)
    {
        $this->db->where('contact_id', $contactId);
        return $this->db->get('contact_book_attachments')->result_array();
    }

    public function delete_contact_attachments($contactId)
    {
        $attachments = $this->get_contact_attachments($contactId);

        foreach ($attachments as $attachment) {
            $file_path = "uploads/contact_book/$contactId/" . $attachment['file_name'];
            if (file_exists($file_path)) {
                @unlink($file_path);
            }
        }

        $this->db->where('contact_id', $contactId);
        return $this->db->delete('contact_book_attachments');
    }

    /**
     * Get a single contact with category name for export
     *
     * @param int $id
     * @return array|null
     */
    public function get_contact_for_export($id)
    {
        $this->db->select(db_prefix() . 'contact_book.*, ' . db_prefix() . 'contact_book_category.name as category_name');
        $this->db->from(db_prefix() . 'contact_book');
        $this->db->join(db_prefix() . 'contact_book_category', db_prefix() . 'contact_book_category.id = ' . db_prefix() . 'contact_book.category', 'left');
        $this->db->where(db_prefix() . 'contact_book.id', (int) $id);
        return $this->db->get()->row_array();
    }

    /**
     * Get contacts with category name for export
     *
     * @param array $ids
     * @param int|null $only_staff_id
     * @return array
     */
    public function get_contacts_for_export($ids = [], $only_staff_id = null)
    {
        $this->db->select(db_prefix() . 'contact_book.*, ' . db_prefix() . 'contact_book_category.name as category_name');
        $this->db->from(db_prefix() . 'contact_book');
        $this->db->join(db_prefix() . 'contact_book_category', db_prefix() . 'contact_book_category.id = ' . db_prefix() . 'contact_book.category', 'left');

        if ($only_staff_id !== null) {
            $this->db->where(db_prefix() . 'contact_book.created_by', (int) $only_staff_id);
        }

        if (!empty($ids)) {
            $this->db->where_in(db_prefix() . 'contact_book.id', $ids);
        }

        return $this->db->get()->result_array();
    }

    /**
     * Build vCard 3.0 string for single or multiple contacts
     *
     * @param array $contacts
     * @return string
     */
    public function build_vcard($contacts)
    {
        if (empty($contacts)) {
            return '';
        }

        // If a single contact is passed (associative array without numeric indices)
        if (isset($contacts['id']) || isset($contacts['firstname'])) {
            $contacts = [$contacts];
        }

        $vcard = '';
        foreach ($contacts as $c) {
            $firstname = isset($c['firstname']) ? trim($c['firstname']) : '';
            $lastname  = isset($c['lastname']) ? trim($c['lastname']) : '';
            $company   = isset($c['company']) ? trim($c['company']) : '';
            $email     = isset($c['email']) ? trim($c['email']) : '';
            $phone     = isset($c['phone']) ? trim($c['phone']) : '';
            $dialCode  = isset($c['country_dial_code']) ? trim($c['country_dial_code']) : '';
            $address   = isset($c['address']) ? trim($c['address']) : '';
            $city      = isset($c['city']) ? trim($c['city']) : '';
            $state     = isset($c['state']) ? trim($c['state']) : '';
            $country   = isset($c['country']) ? trim($c['country']) : '';
            $details   = isset($c['details']) ? trim($c['details']) : '';
            $category  = isset($c['category_name']) ? trim($c['category_name']) : '';

            // If country is numeric ID, get the country name
            if (!empty($country) && is_numeric($country)) {
                $countryName = function_exists('get_country_name') ? get_country_name($country) : '';
                if (!empty($countryName)) {
                    $country = $countryName;
                }
            }

            // Full name
            $fullName = trim($firstname . ' ' . $lastname);
            if (empty($fullName)) {
                $fullName = !empty($company) ? $company : (!empty($email) ? $email : 'Contact');
            }

            // Format phone with dial code
            $fullPhone = $phone;
            if (!empty($dialCode)) {
                $cleanDial = ltrim($dialCode, '+');
                if (strpos($phone, '+' . $cleanDial) !== 0 && strpos($phone, $cleanDial) !== 0) {
                    $fullPhone = '+' . $cleanDial . ' ' . $phone;
                } elseif (strpos($phone, '+') !== 0) {
                    $fullPhone = '+' . $phone;
                }
            }

            // Escaping helper for vCard text values
            $escape = function ($str) {
                $str = str_replace('\\', '\\\\', $str);
                $str = str_replace(["\r\n", "\r", "\n"], "\\n", $str);
                $str = str_replace(',', '\,', $str);
                $str = str_replace(';', '\;', $str);
                return $str;
            };

            $vcard .= "BEGIN:VCARD\r\n";
            $vcard .= "VERSION:3.0\r\n";
            $vcard .= "FN:" . $escape($fullName) . "\r\n";
            $vcard .= "N:" . $escape($lastname) . ";" . $escape($firstname) . ";;;\r\n";

            if (!empty($company)) {
                $vcard .= "ORG:" . $escape($company) . "\r\n";
            }
            if (!empty($fullPhone)) {
                $vcard .= "TEL;TYPE=CELL,VOICE:" . $escape($fullPhone) . "\r\n";
            }
            if (!empty($email)) {
                $vcard .= "EMAIL;TYPE=INTERNET,PREF:" . $escape($email) . "\r\n";
            }
            if (!empty($address) || !empty($city) || !empty($state) || !empty($country)) {
                $vcard .= "ADR;TYPE=WORK:;;" . $escape($address) . ";" . $escape($city) . ";" . $escape($state) . ";;" . $escape($country) . "\r\n";
            }
            if (!empty($category)) {
                $vcard .= "CATEGORIES:" . $escape($category) . "\r\n";
            }
            if (!empty($details)) {
                $vcard .= "NOTE:" . $escape($details) . "\r\n";
            }
            $vcard .= "END:VCARD\r\n";
        }

        return $vcard;
    }
}
