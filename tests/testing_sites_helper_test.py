import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('helper', Path(__file__).resolve().parents[1] / 'scripts/centro-testing-sites.py')
helper = importlib.util.module_from_spec(spec)
spec.loader.exec_module(helper)


class HelperTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        root = Path(self.tmp.name)
        for key in ('BASE', 'QUARANTINE', 'BACKUPS'):
            path = root / key
            path.mkdir()
            p = patch.object(helper, key, path)
            p.start()
            self.addCleanup(p.stop)
        self.site = helper.BASE / 'example'
        self.site.mkdir()
        (self.site / 'wp-config.php').write_text('test fixture, never executed')
        (self.site / 'index.php').write_text('test page')
        self.fingerprint = helper.identity(self.site)
        self.request_id = '00000000-0000-4000-8000-000000000001'
        self.events = []

    def run_deletion(self, fail=None):
        def fake_command(args, **kwargs):
            self.assertNotIn(args[0], ['/usr/bin/tar', '/usr/bin/mysqldump'])
            self.assertNotIn('--remove', args)
        def fake_empty(database):
            self.events.append('database_delete')
            self.assertEqual(database, 'test_db')
            self.assertTrue((helper.BACKUPS / self.request_id / 'result.json').exists())
            if fail == 'delete':
                raise helper.Blocked('Svuotamento fallito')
        references = [None, helper.Blocked('Verifica fallita')] if fail == 'check' else [None, None]
        with patch.object(helper, 'empty_database', side_effect=fake_empty), patch.object(helper, 'validate_target', return_value=self.site), patch.object(helper, 'check_references', side_effect=references), patch.object(helper, 'command', side_effect=fake_command), patch.object(helper.shutil.rmtree, 'avoids_symlink_attacks', True, create=True):
            return helper.delete_site('example', 'test_db', self.fingerprint, self.request_id)

    def test_no_backup_is_created_and_result_is_persisted(self):
        result = self.run_deletion()
        self.assertEqual(result['status'], 'complete')
        self.assertEqual(self.events, ['database_delete'])
        self.assertFalse(self.site.exists())
        self.assertIsNone(result['backup_reference'])
        self.assertEqual([p.name for p in (helper.BACKUPS / self.request_id).iterdir()], ['result.json'])
        self.assertTrue((helper.BACKUPS / self.request_id / 'result.json').exists())

    def test_check_failure_restores_folder_and_never_clears_database(self):
        result = self.run_deletion('check')
        self.assertEqual(result['status'], 'failed')
        self.assertTrue((self.site / 'index.php').exists())
        self.assertNotIn('database_delete', self.events)

    def test_database_failure_keeps_original_folder_in_quarantine_without_backup(self):
        result = self.run_deletion('delete')
        self.assertEqual(result['status'], 'partial')
        self.assertTrue((helper.QUARANTINE / self.request_id / 'site/index.php').exists())
        self.assertFalse((helper.BACKUPS / self.request_id / 'database.sql').exists())

    def test_same_operation_cannot_be_executed_twice(self):
        self.run_deletion('check')
        with self.assertRaises(helper.Blocked):
            self.run_deletion()

    def test_empty_preserves_schema_and_grants_and_quotes_objects(self):
        objects = [[kind, name.encode().hex()] for kind, name in [('BASE TABLE', 'wp_posts'), ('VIEW', 'a`view'), ('EVENT', 'event'), ('TRIGGER', 'trigger'), ('PROCEDURE', 'proc'), ('FUNCTION', 'func')]]
        with patch.object(helper, 'database_objects', side_effect=[objects, []]), patch.object(helper, 'sql', side_effect=['', 'test_db']) as query:
            helper.empty_database('test_db')
        statement = query.call_args_list[0].args[0]
        self.assertIn('DROP TABLE `test_db`.`wp_posts`', statement)
        self.assertIn('DROP VIEW `test_db`.`a``view`', statement)
        self.assertIn('SET FOREIGN_KEY_CHECKS=0', statement)
        for forbidden in ('DROP DATABASE', 'DROP SCHEMA', 'DROP USER', 'REVOKE', '--remove'):
            self.assertNotIn(forbidden, statement)

    def test_remaining_objects_or_missing_schema_fail_verification(self):
        for schema, remaining in [('test_db', [['BASE TABLE', '61']]), ('', [])]:
            with patch.object(helper, 'database_objects', side_effect=[[], remaining]), patch.object(helper, 'sql', side_effect=['', schema]):
                with self.assertRaises(helper.Blocked):
                    helper.empty_database('test_db')

    def test_legacy_destructive_command_is_rejected(self):
        with patch.object(helper.os, 'geteuid', return_value=0), patch.object(helper.os, 'umask'), patch.object(helper, 'delete_site') as deletion:
            with self.assertRaises(helper.Blocked):
                helper.main(['delete', 'example', 'test_db', self.fingerprint, self.request_id])
            deletion.assert_not_called()

    def test_path_traversal_and_protected_names_are_rejected(self):
        for folder in ('../production', '/tmp', 'uploads', '.', 'a/b', '--help'):
            with self.assertRaises(helper.Blocked):
                helper.validate_request(folder, 'test_db', self.fingerprint, self.request_id)
        for db in ('mysql', 'psa', 'test;drop', '../test'):
            with self.assertRaises(helper.Blocked):
                helper.validate_request('example', db, self.fingerprint, self.request_id)

    def test_symlink_tree_is_blocked(self):
        (self.site / 'outside').symlink_to(self.tmp.name)
        with self.assertRaises(helper.Blocked):
            helper.check_tree(self.site)

    def test_fingerprint_detects_replaced_config(self):
        (self.site / 'wp-config.php').write_text('changed')
        self.assertNotEqual(helper.identity(self.site), self.fingerprint)

    def test_shared_database_is_blocked(self):
        with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', return_value={'DB_NAME': 'test_db'}) as parse:
            with self.assertRaises(helper.Blocked):
                helper.check_references(Path('/another/wp-config.php'), 'test_db')
            parse.assert_called_once_with(self.site / 'wp-config.php', reference_only=True)

    def test_unparseable_other_installation_blocks_delete(self):
        with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', side_effect=helper.Blocked('dynamic config')):
            with self.assertRaises(helper.Blocked):
                helper.check_references(Path('/another/wp-config.php'), 'test_db')

    def test_only_recognized_duplicator_views_are_ignored(self):
        for plugin in ('duplicator', 'duplicator-pro'):
            view = helper.BASE / f'wp-content/plugins/{plugin}/installer/dup-installer/templates/default/pages-parts/step3/options-tabs/wp-config.php'
            view.parent.mkdir(parents=True)
            title = 'WP-Config File Setup' if plugin == 'duplicator' else 'SETTINGS: For wp-config.php file'
            view.write_text("<?php defined('DUPXABSPATH') || exit; ?> " + title)
            self.assertTrue(helper.is_duplicator_view(view))
            with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', return_value={'DB_NAME': 'another_db'}) as parse:
                helper.check_references(self.site / 'wp-config.php', 'test_db')
                parse.assert_not_called()
            view.write_text("<?php define('DB_NAME', 'test_db'); // DUPXABSPATH WP-Config File Setup")
            self.assertFalse(helper.is_duplicator_view(view))
            with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', return_value={'DB_NAME': 'test_db'}):
                with self.assertRaises(helper.Blocked):
                    helper.check_references(self.site / 'wp-config.php', 'test_db')
            view.unlink()

    def test_parse_failure_identifies_the_configuration_without_credentials(self):
        with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', side_effect=helper.Blocked('private details')):
            with self.assertRaisesRegex(helper.Blocked, 'example/wp-config.php') as error:
                helper.check_references(Path('/another/wp-config.php'), 'test_db')
            self.assertNotIn('private details', str(error.exception))

    def test_standalone_duplicator_view_and_real_config_remain_distinct(self):
        view = helper.BASE / 'oneteamiberia.es/httpdocs/dup-installer/templates/default/pages-parts/step3/options-tabs/wp-config.php'
        view.parent.mkdir(parents=True)
        view.write_text("<?php defined('DUPXABSPATH') || exit; ?> SETTINGS: For wp-config.php file")
        self.assertTrue(helper.is_duplicator_view(view))
        with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config') as parse:
            helper.check_references(self.site / 'wp-config.php', 'test_db')
            parse.assert_not_called()
        view.write_text("<?php define('DB_NAME', 'test_db'); // DUPXABSPATH SETTINGS: For wp-config.php file")
        self.assertFalse(helper.is_duplicator_view(view))
        with patch.object(helper, 'VHOSTS', helper.BASE), patch.object(helper, 'config', return_value={'DB_NAME': 'test_db'}):
            with self.assertRaises(helper.Blocked):
                helper.check_references(self.site / 'wp-config.php', 'test_db')
        self.assertFalse(helper.is_duplicator_view(self.site / 'wp-config.php'))


if __name__ == '__main__':
    unittest.main()
