import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('provision', Path(__file__).parents[1] / 'scripts/centro-smtp-provision.py')
p = importlib.util.module_from_spec(spec)
spec.loader.exec_module(p)


class ProvisionTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        root = Path(self.tmp.name)
        p.STATE = root / 'state'; p.STATE.mkdir()
        p.BASE = root / 'dkim'; p.BASE.mkdir(); (p.BASE / 'keys').mkdir()
        for name in ('KeyTable', 'SigningTable'): (p.BASE / name).write_text('existing unchanged\n')
        self.request = {'action': 'create', 'id': '12345678-1234-1234-1234-123456789abc', 'domain': 'example.com', 'localPart': 'smtp', 'fingerprint': 'a' * 64, 'password': 'X' * 24}

    def test_existing_resources_are_noop(self):
        state = {k: {'exists': k in ('domain', 'mailbox', 'alias'), 'active': True} for k in ('domain', 'mailbox', 'alias', 'aliasDomain')}
        with patch.object(p, 'account', return_value={'state': state}), patch.object(p, 'run', return_value=json.dumps({'dkim': {'state': 'present', 'selector': 'old'}})):
            self.assertEqual(p.current_plan(self.request)['actions'], [])
        self.assertEqual((p.BASE / 'KeyTable').read_text(), 'existing unchanged\n')

    def test_stale_plan_never_writes(self):
        with patch.object(p, 'current_plan', return_value={'fingerprint': 'b' * 64, 'actions': ['domain']}), patch.object(p, 'account') as account:
            with self.assertRaises(RuntimeError): p.dispatch(self.request)
            account.assert_not_called()
        self.assertFalse((p.STATE / (self.request['id'] + '.json')).exists())

    def test_failure_is_recorded_and_not_replayed(self):
        with patch.object(p, 'current_plan', return_value={'fingerprint': 'a' * 64, 'actions': ['domain']}), patch.object(p, 'account', side_effect=RuntimeError()) as account:
            self.assertEqual(p.dispatch(self.request)['status'], 'needs_review')
            self.assertEqual(p.dispatch(self.request)['status'], 'needs_review')
            self.assertEqual(account.call_count, 1)
        self.assertNotIn('X' * 24, (p.STATE / (self.request['id'] + '.json')).read_text())

    def test_orphan_keys_block_creation(self):
        (p.BASE / 'keys' / 'example.com').mkdir()
        state = {k: {'exists': False, 'active': None} for k in ('domain', 'mailbox', 'alias', 'aliasDomain')}
        with patch.object(p, 'account', return_value={'state': state}), patch.object(p, 'run', return_value=json.dumps({'dkim': {'state': 'missing'}})):
            with self.assertRaisesRegex(RuntimeError, 'existing_key_directory'): p.current_plan(self.request)

    def test_unknown_actions_and_traversal_rejected(self):
        for request in ({'action': 'delete'}, {'action': 'result', 'id': '../../etc/passwd'}, dict(self.request, domain='example.com;id')):
            with self.assertRaises(ValueError): p.validate(request)

    def test_dkim_appends_only_new_entries_and_reloads_without_restart(self):
        calls = []
        def fake_run(args, payload=None):
            calls.append(args)
            if args[0].endswith('opendkim-genkey'):
                directory = Path(args[-1]); selector = args[args.index('-s') + 1]
                (directory / (selector + '.private')).write_text('test-only')
                (directory / (selector + '.txt')).write_text('"v=DKIM1; p=test"')
            return ''
        receipt = {'id': self.request['id']}
        with patch.object(p, 'run', side_effect=fake_run), patch.object(p, 'dkim_identity', return_value=(0, 0)), patch.object(p.os, 'chown') as chown:
            p.new_dkim('example.com', receipt, lambda: None)
            self.assertEqual(chown.call_count, 3)
            self.assertTrue(all(call.args[1:] == (0, 0) for call in chown.call_args_list))
        for name in ('KeyTable', 'SigningTable'):
            self.assertTrue((p.BASE / name).read_text().startswith('existing unchanged\n'))
            self.assertEqual((p.BASE / name).read_text().count('example.com'), 3 if name == 'KeyTable' else 2)
        self.assertIn(['/bin/systemctl', 'reload', 'opendkim'], calls)
        self.assertFalse(any('restart' in call for call in calls))

    def test_inactive_existing_account_blocks(self):
        state = {k: {'exists': k == 'domain', 'active': False} for k in ('domain', 'mailbox', 'alias', 'aliasDomain')}
        with patch.object(p, 'account', return_value={'state': state}), patch.object(p, 'run', return_value=json.dumps({'dkim': {'state': 'missing'}})):
            with self.assertRaisesRegex(RuntimeError, 'inactive_resource'): p.current_plan(self.request)

    def test_identity_uses_effective_daemon_uid_not_account_name(self):
        self.assertEqual(p.parse_dkim_identity('Name:\topendkim\nUid:\t0 0 0 0\nGid:\t0 0 0 0\n'), (0, 0))
        self.assertEqual(p.parse_dkim_identity('Name:\topendkim\nUid:\t0 110 110 110\nGid:\t0 115 115 115\n'), (110, 115))
        with self.assertRaises(RuntimeError): p.parse_dkim_identity('Name:\tother\nUid:\t0 0\nGid:\t0 0\n')


if __name__ == '__main__': unittest.main()
