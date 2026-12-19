<?php

declare(strict_types=1);

require __DIR__ . "/../vendor/autoload.php";

use WoohooLabs\Larva\Connection\MySqlPdoConnection;
use WoohooLabs\Worm\Examples\Infrastructure\Factory\ClassFactory;
use WoohooLabs\Worm\Examples\Infrastructure\Factory\CourseFactory;
use WoohooLabs\Worm\Examples\Infrastructure\Factory\StudentFactory;
use WoohooLabs\Worm\Examples\Infrastructure\Model\ClassModel;
use WoohooLabs\Worm\Examples\Infrastructure\Model\ClassStudentModel;
use WoohooLabs\Worm\Examples\Infrastructure\Model\CourseModel;
use WoohooLabs\Worm\Examples\Infrastructure\Model\StudentModel;
use WoohooLabs\Worm\Examples\Infrastructure\Repository\CourseRepository;
use WoohooLabs\Worm\Worm;

$database = getenv("MYSQL_DATABASE");
$user = getenv("MYSQL_USER");
$password = getenv("MYSQL_PASSWORD");
if ($database === false || $user === false || $password === false) {
    throw new RuntimeException("Set MYSQL_DATABASE, MYSQL_USER and MYSQL_PASSWORD to run the example.");
}

// Only changed course and class columns are written during the example transaction.
$worm = Worm::create(
    new MySqlPdoConnection(
        "worm-examples-mysql",
        3306,
        $database,
        $user,
        $password,
        isLogging: true
    ),
    trackChanges: true
);
$identityMap = $worm->getIdentityMap();

// Create models
$studentModel = new StudentModel();
$classStudentModel = new ClassStudentModel();
$classModel = new ClassModel($classStudentModel, $studentModel);
$courseModel = new CourseModel($classModel);

// Instantiate factories
$studentFactory = new StudentFactory($identityMap, $studentModel);
$classFactory = new ClassFactory($identityMap, $classModel, $studentFactory);
$courseFactory = new CourseFactory($identityMap, $courseModel, $classFactory);

// Create repository
$courseRepository = new CourseRepository($worm, $courseModel, $courseFactory);

// Get courses which have classes in room number 1
$courses = $courseRepository->getCoursesInRoom(1);

echo "<pre>";
echo "Memory usage: " . (memory_get_peak_usage() / 1024 / 1024) . " MB";
echo "<h1>Courses:</h1>";

// Modify some attributes of the first course
$firstCourse = $courses[0] ?? null;
if ($firstCourse === null) {
    echo "No courses in room 1.</pre>";
    return;
}
$firstCourse->setName("Operating Systems Architecture 2");
$firstCourse->setDescription("Very advanced topics");

// Delete the second course
//$firstCourse->removeClass(1);

$courseRepository->save($firstCourse);

// The example repository rolls the transaction back to keep the fixtures reusable.
foreach ($worm->getConnection()->getLog() as $query) {
    if (str_starts_with(ltrim($query["sql"]), "UPDATE")) {
        echo htmlspecialchars($query["sql"]) . "\n";
    }
}

print_r($courseRepository->getCoursesInRoom(1));

echo "</pre>";
