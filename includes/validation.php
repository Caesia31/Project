<?php
/**
 * Input Validation and Sanitization Functions
 * Centralized validation for form inputs
 */

class Validator {
    
    /**
     * Validate required fields
     */
    public static function required($value, $fieldName = 'Field') {
        if (empty(trim($value))) {
            return ['valid' => false, 'message' => "$fieldName is required"];
        }
        return ['valid' => true];
    }
    
    /**
     * Validate email format
     */
    public static function email($email) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'message' => 'Please enter a valid email address'];
        }
        return ['valid' => true];
    }
    
    /**
     * Validate phone number
     */
    public static function phone($phone) {
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        if (strlen($cleaned) < 8 || strlen($cleaned) > 15) {
            return ['valid' => false, 'message' => 'Please enter a valid phone number'];
        }
        return ['valid' => true];
    }
    
    /**
     * Validate password strength
     */
    public static function password($password) {
        if (strlen($password) < 6) {
            return ['valid' => false, 'message' => 'Password must be at least 6 characters long'];
        }
        return ['valid' => true];
    }
    
    /**
     * Validate text length
     */
    public static function textLength($text, $minLength = 0, $maxLength = 1000, $fieldName = 'Text') {
        $length = strlen(trim($text));
        
        if ($length < $minLength) {
            return ['valid' => false, 'message' => "$fieldName must be at least $minLength characters long"];
        }
        
        if ($length > $maxLength) {
            return ['valid' => false, 'message' => "$fieldName cannot exceed $maxLength characters"];
        }
        
        return ['valid' => true];
    }
    
    /**
     * Validate date format and ensure it's not in the past
     */
    public static function futureDate($date, $fieldName = 'Date') {
        if (!$date) {
            return ['valid' => false, 'message' => "$fieldName is required"];
        }
        
        $dateObj = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dateObj) {
            return ['valid' => false, 'message' => "$fieldName must be in valid format"];
        }
        
        $today = new DateTime();
        $today->setTime(0, 0, 0);
        
        if ($dateObj < $today) {
            return ['valid' => false, 'message' => "$fieldName cannot be in the past"];
        }
        
        return ['valid' => true];
    }
    
    /**
     * Validate numeric value
     */
    public static function numeric($value, $fieldName = 'Value') {
        if (!is_numeric($value)) {
            return ['valid' => false, 'message' => "$fieldName must be a valid number"];
        }
        return ['valid' => true];
    }
    
    /**
     * Validate value is in allowed list
     */
    public static function inArray($value, $allowedValues, $fieldName = 'Value') {
        if (!in_array($value, $allowedValues)) {
            return ['valid' => false, 'message' => "$fieldName contains an invalid selection"];
        }
        return ['valid' => true];
    }
    
    /**
     * Sanitize string input
     */
    public static function sanitizeString($input) {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
    
    /**
     * Sanitize and validate task posting data
     */
    public static function validateTaskData($data) {
        $errors = [];
        
        // Validate required fields
        $requiredFields = ['client_name', 'client_phone', 'title', 'description', 'trade_category', 'location', 'deadline'];
        foreach ($requiredFields as $field) {
            $validation = self::required($data[$field] ?? '', ucfirst(str_replace('_', ' ', $field)));
            if (!$validation['valid']) {
                $errors[] = $validation['message'];
            }
        }
        
        // Validate specific fields
        if (!empty($data['client_phone'])) {
            $phoneValidation = self::phone($data['client_phone']);
            if (!$phoneValidation['valid']) {
                $errors[] = $phoneValidation['message'];
            }
        }
        
        if (!empty($data['title'])) {
            $titleValidation = self::textLength($data['title'], 10, 100, 'Task title');
            if (!$titleValidation['valid']) {
                $errors[] = $titleValidation['message'];
            }
        }
        
        if (!empty($data['description'])) {
            $descValidation = self::textLength($data['description'], 20, 1000, 'Task description');
            if (!$descValidation['valid']) {
                $errors[] = $descValidation['message'];
            }
        }
        
        if (!empty($data['deadline'])) {
            $dateValidation = self::futureDate($data['deadline'], 'Deadline');
            if (!$dateValidation['valid']) {
                $errors[] = $dateValidation['message'];
            }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }
    
    /**
     * Sanitize and validate booking data
     */
    public static function validateBookingData($data) {
        $errors = [];
        
        // Validate required fields
        $requiredFields = ['client_name', 'client_phone', 'service_type', 'description', 'location', 'preferred_date'];
        foreach ($requiredFields as $field) {
            $validation = self::required($data[$field] ?? '', ucfirst(str_replace('_', ' ', $field)));
            if (!$validation['valid']) {
                $errors[] = $validation['message'];
            }
        }
        
        // Validate specific fields
        if (!empty($data['client_phone'])) {
            $phoneValidation = self::phone($data['client_phone']);
            if (!$phoneValidation['valid']) {
                $errors[] = $phoneValidation['message'];
            }
        }
        
        if (!empty($data['description'])) {
            $descValidation = self::textLength($data['description'], 10, 500, 'Service description');
            if (!$descValidation['valid']) {
                $errors[] = $descValidation['message'];
            }
        }
        
        if (!empty($data['preferred_date'])) {
            $dateValidation = self::futureDate($data['preferred_date'], 'Preferred date');
            if (!$dateValidation['valid']) {
                $errors[] = $dateValidation['message'];
            }
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }
    
    /**
     * Sanitize and validate application data
     */
    public static function validateApplicationData($data) {
        $errors = [];
        
        // Validate required fields
        $requiredFields = ['tradesperson_name', 'tradesperson_phone', 'proposal'];
        foreach ($requiredFields as $field) {
            $validation = self::required($data[$field] ?? '', ucfirst(str_replace('_', ' ', $field)));
            if (!$validation['valid']) {
                $errors[] = $validation['message'];
            }
        }
        
        // Validate specific fields
        if (!empty($data['tradesperson_phone'])) {
            $phoneValidation = self::phone($data['tradesperson_phone']);
            if (!$phoneValidation['valid']) {
                $errors[] = $phoneValidation['message'];
            }
        }
        
        if (!empty($data['proposal'])) {
            $proposalValidation = self::textLength($data['proposal'], 20, 1000, 'Proposal');
            if (!$proposalValidation['valid']) {
                $errors[] = $proposalValidation['message'];
            }
        }
        
        if (!empty($data['quoted_price']) && !is_numeric(str_replace(',', '', $data['quoted_price']))) {
            $errors[] = 'Quoted price must be a valid number';
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }
}
?>