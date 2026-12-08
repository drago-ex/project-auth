<?php declare(strict_types=1);

/**
 * Test: App\Model\User\UserAuthenticator
 */

use App\Model\User\UserAuthenticator;
use App\Model\User\UserEntity;
use App\Model\User\UserRepository;
use App\Model\User\UserRoleRepository;
use Dibi\Connection;
use Drago\Permission\Role;
use Nette\Security\AuthenticationException;
use Nette\Security\Authorizator;
use Nette\Security\Passwords;
use Nette\Security\Permission;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


/**
 * The roles of the users in memory.
 * @param list<string> $roles
 */
function createRoles(array $roles = []): UserRoleRepository
{
	return new readonly class (new Connection(['driver' => 'mysqli', 'lazy' => true]), $roles) extends UserRoleRepository {
		/** @param list<string> $roles */
		public function __construct(
			Connection $connection,
			private array $roles,
		) {
			parent::__construct($connection);
		}


		public function getRoles(int $userId): array
		{
			return $this->roles;
		}
	};
}


test('Unknown email costs a password hash, so the response time does not reveal accounts', function () {
	$passwords = new class extends Passwords {
		public int $hashed = 0;


		public function hash(#[SensitiveParameter] string $password): string
		{
			$this->hashed++;
			return parent::hash($password);
		}
	};

	$repository = new class (new Connection(['driver' => 'mysqli', 'lazy' => true])) extends UserRepository {
		public function findUserByEmail(string $email): ?UserEntity
		{
			return null;
		}
	};

	$authenticator = new UserAuthenticator($passwords, $repository, createRoles());

	Assert::exception(
		fn() => $authenticator->authenticate('nobody@example.com', 'secret'),
		AuthenticationException::class,
	);
	Assert::same(1, $passwords->hashed);
});


test('An unconfirmed account cannot sign in, but only after the right password', function () {
	$passwords = new Passwords;
	$user = new UserEntity;
	$user->id = 1;
	$user->email = 'new@example.com';
	$user->password = $passwords->hash('correct horse battery staple');
	$user->verifiedAt = null;

	$repository = new class (new Connection(['driver' => 'mysqli', 'lazy' => true]), $user) extends UserRepository {
		public function __construct(
			Connection $connection,
			private UserEntity $user,
		) {
			parent::__construct($connection);
		}


		public function findUserByEmail(string $email): ?UserEntity
		{
			return $this->user;
		}
	};

	$authenticator = new UserAuthenticator($passwords, $repository, createRoles());

	$e = Assert::exception(
		fn() => $authenticator->authenticate('new@example.com', 'wrong password'),
		AuthenticationException::class,
	);
	Assert::notSame(Nette\Security\Authenticator::NotApproved, $e->getCode());

	Assert::exception(
		fn() => $authenticator->authenticate('new@example.com', 'correct horse battery staple'),
		AuthenticationException::class,
		null,
		Nette\Security\Authenticator::NotApproved,
	);
});


/**
 * Signs in a confirmed user whose stored roles are $roles.
 * @param list<string> $roles
 * @return list<string> the roles of the identity
 */
function signInRoles(array $roles, ?Authorizator $authorizator): array
{
	$passwords = new Passwords;
	$user = new UserEntity;
	$user->id = 1;
	$user->email = 'user@example.com';
	$user->password = $passwords->hash('correct horse battery staple');
	$user->verifiedAt = new DateTimeImmutable;

	$repository = new class (new Connection(['driver' => 'mysqli', 'lazy' => true]), $user) extends UserRepository {
		public function __construct(
			Connection $connection,
			private UserEntity $user,
		) {
			parent::__construct($connection);
		}


		public function findUserByEmail(string $email): ?UserEntity
		{
			return $this->user;
		}
	};

	$authenticator = new UserAuthenticator($passwords, $repository, createRoles($roles), authorizator: $authorizator);
	return $authenticator->authenticate('user@example.com', 'correct horse battery staple')->getRoles();
}


test('Stored roles the ACL does not know are dropped, and a user without roles is "user"', function () {
	$acl = new Permission;
	$acl->addRole(Role::Guest);
	$acl->addRole(Role::User, Role::Guest);
	$acl->addRole(Role::Admin, Role::User);

	Assert::same([Role::Admin], signInRoles([Role::Admin, 'removed-moderator'], $acl));
	Assert::same([Role::User], signInRoles(['removed-moderator'], $acl));
	Assert::same([Role::User], signInRoles([], $acl));
	Assert::same(['moderator'], signInRoles(['moderator'], null));
});
