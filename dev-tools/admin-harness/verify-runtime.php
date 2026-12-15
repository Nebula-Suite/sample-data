<?php

declare(strict_types=1);

// Read-only Magento integration probe. Runs in its own process; does not save users, roles or store configuration.
$root = getenv('NEBULA_MAGENTO_ROOT') ?: dirname(__DIR__, 3);
require $root . '/app/bootstrap.php';
$om = \Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$om->configure($om->get(\Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));

$role = (new ReflectionClass(\Magento\Authorization\Model\Role::class))->newInstanceWithoutConstructor();
$user = (new ReflectionClass(\Magento\User\Model\User::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($user, '_role'))->setValue($user, $role);
$session = new class ($user) extends \Magento\Backend\Model\Auth\Session {
    public function __construct(private \Magento\User\Model\User $probeUser) {}
    public function getUser(): \Magento\User\Model\User { return $this->probeUser; }
};
$scope = new class implements \Magento\Framework\App\Config\ScopeConfigInterface {
    public array $values = [1 => 1, 2 => 0];
    public function getValue($path = null, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null) { return $this->values[$scopeCode] ?? 0; }
    public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null) { return false; }
};
$sharedProperty = new ReflectionProperty($om, '_sharedInstances');
$shared = $sharedProperty->getValue($om);
$shared[\Nebula\Component\Model\Condition\ConditionEvaluator::class] = new \Nebula\Component\Model\Condition\ConditionEvaluator($scope, $session);
$sharedProperty->setValue($om, $shared);
$request = $om->get(\Magento\Framework\App\RequestInterface::class);
$raw = ['id' => 'release_probe', 'acl' => 'Magento_Backend::admin', 'layout' => [[
    'if' => ['all' => [['role' => 'Administrators'], ['config' => 'release/feature', 'value' => 1]]],
    'then' => [['type' => 'section', 'id' => 'private']],
    'else' => [['type' => 'section', 'id' => 'public']],
]]];
$loader = new class ($raw) extends \Nebula\Component\Model\Definition\Loader {
    public function __construct(private array $definition) {}
    public function load(string $type, string $id): array { return [$this->definition]; }
};
$cache = new class implements \Magento\Framework\App\CacheInterface {
    public array $values = [];
    public function getFrontend() { return null; }
    public function load($identifier) { return $this->values[$identifier] ?? false; }
    public function save($data, $identifier, $tags = [], $lifeTime = null) { $this->values[$identifier] = $data; return true; }
    public function remove($identifier) { unset($this->values[$identifier]); return true; }
    public function clean($tags = []) { $this->values = []; return true; }
};
$temp = sys_get_temp_dir() . '/nebula-runtime-probe-' . bin2hex(random_bytes(6));
mkdir($temp . '/generated/nebula', 0777, true);
file_put_contents($temp . '/generated/nebula/definitions.php', '<?php return ' . var_export(['form:release_probe' => $raw], true) . ';');
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
};
foreach (['developer', 'default', 'production'] as $mode) {
    (new ReflectionProperty(\Nebula\Component\Model\Definition\Resolver::class, 'compiledManifest'))->setValue(null, null);
    $state = new \Magento\Framework\App\State($om->get(\Magento\Framework\Config\ScopeInterface::class), $mode);
    $resolver = $om->create(\Nebula\Component\Model\Definition\Resolver::class, [
        'loader' => $loader, 'cache' => $cache, 'appState' => $state,
        'directoryList' => new \Magento\Framework\App\Filesystem\DirectoryList($temp),
    ]);
    $role->setData('role_name', 'Administrators');
    $scope->values = [1 => 1, 2 => 0];
    $request->setParam('store', 1);
    $check(isset($resolver->resolveLive('form', 'release_probe')['layout'][0]['if']), "$mode compiled a request-specific branch");
    $check($resolver->resolve('form', 'release_probe')['layout'][0]['id'] === 'private', "$mode authorized branch failed");
    $role->setData('role_name', 'Editors');
    $check($resolver->resolve('form', 'release_probe')['layout'][0]['id'] === 'public', "$mode leaked a cached role branch");
    $role->setData('role_name', 'Administrators');
    $request->setParam('store', 2);
    $check($resolver->resolve('form', 'release_probe')['layout'][0]['id'] === 'public', "$mode ignored the selected store");
    $scope->values[2] = 1;
    $check($resolver->resolve('form', 'release_probe')['layout'][0]['id'] === 'private', "$mode froze store configuration in cache");
}
$payload = reset($cache->values);
$check(is_string($payload) && isset(json_decode($payload, true)['layout'][0]['if']), 'Shared cache contains a selected branch');

$gate = new class implements \Magento\Framework\AuthorizationInterface {
    public function isAllowed($resource, $privilege = null) { return $resource === 'Magento_Backend::admin'; }
};
$access = new \Nebula\Component\Model\Authorization\DefinitionAccessControl($gate);
$definition = ['id' => 'release_private', 'acl' => 'Magento_Backend::admin', '_requiredAcl' => ['Vendor_Module::private'], 'columns' => ['id' => ['type' => 'text']]];
$provider = new class extends \Nebula\Grid\Model\GridDataLoader {
    public function __construct() {}
    public function load(array $definition, \Magento\Framework\App\RequestInterface $request, int $page, int $pageSize, string $sort, string $sortDir, ?array $filters = null): array { throw new RuntimeException('Denied grid provider was called'); }
};
$grid = $om->create(\Nebula\Grid\Block\Grid::class, ['definitionAccessControl' => $access, 'gridDataLoader' => $provider,
    'data' => ['grid_id' => 'release_private', 'inline_definition' => $definition]]);
$check($grid->toHtml() === '', 'Denied embedded grid rendered');
$check($grid->getItems() === [], 'Denied embedded grid returned rows');
$check($grid->getTotalCount() === 0, 'Denied embedded grid returned a count');

$formProvider = new class extends \Nebula\Component\Model\DataProviderResolver {
    public function __construct() {}
    public function fetch(string $alias, array $config, array $params = []): array { throw new RuntimeException('Denied form provider was called'); }
};
$formDefinition = ['id' => 'release_private', 'acl' => 'Magento_Backend::admin', '_requiredAcl' => ['Vendor_Module::private'],
    'fieldsets' => ['general' => ['fields' => ['title' => ['type' => 'text']]]], 'dataSource' => ['provider' => 'private.entity']];
$form = $om->create(\Nebula\Form\Block\Form::class, ['definitionAccessControl' => $access, 'dataProviderResolver' => $formProvider,
    'data' => ['form_id' => 'release_private', 'inline_definition' => $formDefinition]]);
$check($form->toHtml() === '', 'Denied embedded form rendered');
$check($form->getEntityData() === [], 'Denied embedded form returned entity data');

echo "Runtime integration: $checks checks passed (three modes, two roles, two stores, warm cache and denied embedded grid/form).\n";
