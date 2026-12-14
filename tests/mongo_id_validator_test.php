<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/utils/MongoIdValidator.php';

if (!MongoIdValidator::isValid('507f1f77bcf86cd799439011')) {
    throw new RuntimeException('Debe aceptar un ObjectId valido.');
}

if (!MongoIdValidator::isValid('507F1F77BCF86CD799439011')) {
    throw new RuntimeException('Debe aceptar un ObjectId hexadecimal en mayusculas.');
}

foreach (['', '507f1f77bcf86cd79943901', '507f1f77bcf86cd79943901g', "507f1f77bcf86cd799439011\n"] as $invalidId) {
    if (MongoIdValidator::isValid($invalidId)) {
        throw new RuntimeException('Debe rechazar un ObjectId mal formado.');
    }
}

fwrite(STDOUT, "Pruebas de ObjectId correctas.\n");
