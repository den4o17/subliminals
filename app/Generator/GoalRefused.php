<?php

namespace App\Generator;

use RuntimeException;

/**
 * Модель или фильтр отказались делать трек на эту цель. Сообщение показывается пользователю.
 */
final class GoalRefused extends RuntimeException {}
