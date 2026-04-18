<?php
/**
 * Реализовать проверку заполнения обязательных полей формы в предыдущей
 * с использованием Cookies, а также заполнение формы по умолчанию ранее
 * введенными значениями.
 */

// Отправляем браузеру правильную кодировку
header('Content-Type: text/html; charset=UTF-8');

// Настройки подключения к БД
$host = 'localhost';
$dbname = 'u82665';
$username = 'u82665';
$password = '3079533';

// Подключение к БД
try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

// Функции валидации
function validateFullname($fullname) {
    if (empty($fullname)) {
        return 'ФИО обязательно для заполнения';
    }
    if (strlen($fullname) > 150) {
        return 'ФИО не должно превышать 150 символов';
    }
    if (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $fullname)) {
        preg_match_all('/[^a-zA-Zа-яА-ЯёЁ\s\-]/u', $fullname, $matches);
        $invalidChars = array_unique($matches[0]);
        return 'ФИО содержит недопустимые символы: ' . implode(', ', $invalidChars);
    }
    return null;
}

function validatePhone($phone) {
    if (!empty($phone)) {
        if (strlen($phone) > 50) {
            return 'Телефон не должен превышать 50 символов';
        }
        if (!preg_match('/^[\+\d\s\-\(\)]+$/', $phone)) {
            preg_match_all('/[^+\d\s\-\(\)]/', $phone, $matches);
            $invalidChars = array_unique($matches[0]);
            return 'Телефон содержит недопустимые символы: ' . implode(', ', $invalidChars);
        }
    }
    return null;
}

function validateEmail($email) {
    if (empty($email)) {
        return 'E-mail обязателен для заполнения';
    }
    if (strlen($email) > 100) {
        return 'E-mail не должен превышать 100 символов';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Некорректный формат e-mail';
    }
    return null;
}

function validateBirthdate($birthdate) {
    if (!empty($birthdate)) {
        $date = DateTime::createFromFormat('Y-m-d', $birthdate);
        if (!$date || $date->format('Y-m-d') !== $birthdate) {
            return 'Некорректная дата рождения';
        }
        if ($date > new DateTime()) {
            return 'Дата рождения не может быть в будущем';
        }
        if ($date < new DateTime('1900-01-01')) {
            return 'Дата рождения не может быть ранее 1900 года';
        }
    }
    return null;
}

function validateGender($gender) {
    $allowed = ['male', 'female', 'other', 'unspecified'];
    if (!in_array($gender, $allowed)) {
        return 'Некорректное значение пола';
    }
    return null;
}

function validateLanguages($languages, $pdo) {
    if (empty($languages)) {
        return 'Выберите хотя бы один язык программирования';
    }
    if (count($languages) > 12) {
        return 'Выбрано слишком много языков (максимум 12)';
    }
    
    $invalidLanguages = [];
    foreach ($languages as $lang) {
        if (!preg_match('/^[a-zA-Z\+\#]+$/', $lang)) {
            $invalidLanguages[] = $lang;
        }
    }
    
    if (!empty($invalidLanguages)) {
        return 'Недопустимые символы в языках: ' . implode(', ', $invalidLanguages);
    }
    
    $placeholders = str_repeat('?,', count($languages) - 1) . '?';
    $stmt = $pdo->prepare("SELECT name FROM programming_languages WHERE name IN ($placeholders)");
    $stmt->execute($languages);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    $notFound = array_diff($languages, $existing);
    if (!empty($notFound)) {
        return 'Следующие языки не поддерживаются: ' . implode(', ', $notFound);
    }
    return null;
}

function validateBiography($bio) {
    if (!empty($bio)) {
        if (strlen($bio) > 10000) {
            return 'Биография не должна превышать 10000 символов';
        }
        if (!preg_match('/^[А-Яа-яЁёA-Za-z0-9\s\.,!?\-:;\(\)\"\'@#$%^&*+=<>]{0,10000}$/u', $bio)) {
            return 'Биография содержит недопустимые символы';
        }
    }
    return null;
}

function validateContract($contract) {
    if ($contract != 'on') {
        return 'Необходимо подтвердить ознакомление с контрактом';
    }
    return null;
}

// Обработка GET-запроса (показ формы)
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    $messages = array();
    
    // Проверяем куку успешного сохранения
    if (!empty($_COOKIE['save'])) {
        setcookie('save', '', 100000);
        $messages[] = '<div class="success">✅ Спасибо, данные успешно сохранены!</div>';
    }
    
    // Инициализируем массивы для ошибок и значений
    $errors = array();
    $values = array();
    
    // Список всех полей
    $fields = ['fio', 'phone', 'email', 'birthdate', 'gender', 'languages', 'bio', 'contract'];
    
    // Заполняем массивы ошибок и значений
    foreach ($fields as $field) {
        $errors[$field] = !empty($_COOKIE[$field . '_error']);
        $values[$field] = '';
    }
    
    // Выводим сообщения об ошибках и удаляем куки
    if ($errors['fio'] && !empty($_COOKIE['fio_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "ФИО": ' . htmlspecialchars($_COOKIE['fio_error_msg']) . '</div>';
        setcookie('fio_error', '', 100000);
        setcookie('fio_error_msg', '', 100000);
        setcookie('fio_value', '', 100000);
    }
    if ($errors['phone'] && !empty($_COOKIE['phone_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Телефон": ' . htmlspecialchars($_COOKIE['phone_error_msg']) . '</div>';
        setcookie('phone_error', '', 100000);
        setcookie('phone_error_msg', '', 100000);
        setcookie('phone_value', '', 100000);
    }
    if ($errors['email'] && !empty($_COOKIE['email_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "E-mail": ' . htmlspecialchars($_COOKIE['email_error_msg']) . '</div>';
        setcookie('email_error', '', 100000);
        setcookie('email_error_msg', '', 100000);
        setcookie('email_value', '', 100000);
    }
    if ($errors['birthdate'] && !empty($_COOKIE['birthdate_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Дата рождения": ' . htmlspecialchars($_COOKIE['birthdate_error_msg']) . '</div>';
        setcookie('birthdate_error', '', 100000);
        setcookie('birthdate_error_msg', '', 100000);
        setcookie('birthdate_value', '', 100000);
    }
    if ($errors['gender'] && !empty($_COOKIE['gender_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Пол": ' . htmlspecialchars($_COOKIE['gender_error_msg']) . '</div>';
        setcookie('gender_error', '', 100000);
        setcookie('gender_error_msg', '', 100000);
        setcookie('gender_value', '', 100000);
    }
    if ($errors['languages'] && !empty($_COOKIE['languages_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Языки программирования": ' . htmlspecialchars($_COOKIE['languages_error_msg']) . '</div>';
        setcookie('languages_error', '', 100000);
        setcookie('languages_error_msg', '', 100000);
        setcookie('languages_value', '', 100000);
    }
    if ($errors['bio'] && !empty($_COOKIE['bio_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Биография": ' . htmlspecialchars($_COOKIE['bio_error_msg']) . '</div>';
        setcookie('bio_error', '', 100000);
        setcookie('bio_error_msg', '', 100000);
        setcookie('bio_value', '', 100000);
    }
    if ($errors['contract'] && !empty($_COOKIE['contract_error_msg'])) {
        $messages[] = '<div class="error">❌ Ошибка в поле "Согласие": ' . htmlspecialchars($_COOKIE['contract_error_msg']) . '</div>';
        setcookie('contract_error', '', 100000);
        setcookie('contract_error_msg', '', 100000);
        setcookie('contract_value', '', 100000);
    }
    
    // Получаем сохранённые значения полей из кук (на 1 год)
    $values['fio'] = empty($_COOKIE['fio_value']) ? '' : $_COOKIE['fio_value'];
    $values['phone'] = empty($_COOKIE['phone_value']) ? '' : $_COOKIE['phone_value'];
    $values['email'] = empty($_COOKIE['email_value']) ? '' : $_COOKIE['email_value'];
    $values['birthdate'] = empty($_COOKIE['birthdate_value']) ? '' : $_COOKIE['birthdate_value'];
    $values['gender'] = empty($_COOKIE['gender_value']) ? 'unspecified' : $_COOKIE['gender_value'];
    $values['languages'] = empty($_COOKIE['languages_value']) ? [] : explode(',', $_COOKIE['languages_value']);
    $values['bio'] = empty($_COOKIE['bio_value']) ? '' : $_COOKIE['bio_value'];
    $values['contract'] = empty($_COOKIE['contract_value']) ? '' : $_COOKIE['contract_value'];
    
    // Включаем форму
    include('form.php');
}
// Обработка POST-запроса (валидация и сохранение)
else {
    $errors = FALSE;
    
    // Валидация ФИО
    $fio_error = validateFullname($_POST['fio']);
    if ($fio_error) {
        setcookie('fio_error', '1', time() + 24 * 60 * 60);
        setcookie('fio_error_msg', $fio_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('fio_value', $_POST['fio'], time() + 365 * 24 * 60 * 60);
    
    // Валидация телефона
    $phone_error = validatePhone($_POST['phone']);
    if ($phone_error) {
        setcookie('phone_error', '1', time() + 24 * 60 * 60);
        setcookie('phone_error_msg', $phone_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('phone_value', $_POST['phone'], time() + 365 * 24 * 60 * 60);
    
    // Валидация email
    $email_error = validateEmail($_POST['email']);
    if ($email_error) {
        setcookie('email_error', '1', time() + 24 * 60 * 60);
        setcookie('email_error_msg', $email_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('email_value', $_POST['email'], time() + 365 * 24 * 60 * 60);
    
    // Валидация даты рождения
    $birthdate_error = validateBirthdate($_POST['birthdate']);
    if ($birthdate_error) {
        setcookie('birthdate_error', '1', time() + 24 * 60 * 60);
        setcookie('birthdate_error_msg', $birthdate_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('birthdate_value', $_POST['birthdate'], time() + 365 * 24 * 60 * 60);
    
    // Валидация пола
    $gender = isset($_POST['gender']) ? $_POST['gender'] : 'unspecified';
    $gender_error = validateGender($gender);
    if ($gender_error) {
        setcookie('gender_error', '1', time() + 24 * 60 * 60);
        setcookie('gender_error_msg', $gender_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('gender_value', $gender, time() + 365 * 24 * 60 * 60);
    
    // Валидация языков
    $languages = isset($_POST['fav_langs']) ? $_POST['fav_langs'] : [];
    $languages_error = validateLanguages($languages, $pdo);
    if ($languages_error) {
        setcookie('languages_error', '1', time() + 24 * 60 * 60);
        setcookie('languages_error_msg', $languages_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('languages_value', implode(',', $languages), time() + 365 * 24 * 60 * 60);
    
    // Валидация биографии
    $bio_error = validateBiography($_POST['bio']);
    if ($bio_error) {
        setcookie('bio_error', '1', time() + 24 * 60 * 60);
        setcookie('bio_error_msg', $bio_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('bio_value', $_POST['bio'], time() + 365 * 24 * 60 * 60);
    
    // Валидация контракта
    $contract = isset($_POST['contract_agreed']) ? $_POST['contract_agreed'] : '';
    $contract_error = validateContract($contract);
    if ($contract_error) {
        setcookie('contract_error', '1', time() + 24 * 60 * 60);
        setcookie('contract_error_msg', $contract_error, time() + 24 * 60 * 60);
        $errors = TRUE;
    }
    setcookie('contract_value', $contract, time() + 365 * 24 * 60 * 60);
    
    // Если есть ошибки - перезагружаем страницу
    if ($errors) {
        header('Location: index.php');
        exit();
    }
    
    // Если ошибок нет - удаляем куки с признаками ошибок
    $error_fields = ['fio', 'phone', 'email', 'birthdate', 'gender', 'languages', 'bio', 'contract'];
    foreach ($error_fields as $field) {
        setcookie($field . '_error', '', 100000);
        setcookie($field . '_error_msg', '', 100000);
    }
    
    // Сохранение в БД
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("
            INSERT INTO applications (fullname, phone, email, birthdate, gender, biography, contract_agreed)
            VALUES (:fullname, :phone, :email, :birthdate, :gender, :biography, :contract)
        ");
        
        $stmt->execute([
            ':fullname' => $_POST['fio'],
            ':phone' => $_POST['phone'] ?: null,
            ':email' => $_POST['email'],
            ':birthdate' => $_POST['birthdate'] ?: null,
            ':gender' => $gender,
            ':biography' => $_POST['bio'] ?: null,
            ':contract' => isset($_POST['contract_agreed']) ? 1 : 0
        ]);
        
        $applicationId = $pdo->lastInsertId();
        
        $stmtLang = $pdo->prepare("SELECT id FROM programming_languages WHERE name = ?");
        $stmtInsert = $pdo->prepare("INSERT INTO application_languages (application_id, language_id) VALUES (?, ?)");
        
        foreach ($languages as $langName) {
            $stmtLang->execute([$langName]);
            $langId = $stmtLang->fetchColumn();
            if ($langId) {
                $stmtInsert->execute([$applicationId, $langId]);
            }
        }
        
        $pdo->commit();
        
        // Сохраняем куку об успешном сохранении
        setcookie('save', '1', time() + 24 * 60 * 60);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        setcookie('save_error', '1', time() + 24 * 60 * 60);
        setcookie('save_error_msg', 'Ошибка БД: ' . $e->getMessage(), time() + 24 * 60 * 60);
    }
    
    // Перенаправление
    header('Location: index.php');
    exit();
}
?>
