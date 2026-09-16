remote_host='vigou0c5@199.79.62.31'
known_hosts_file='/tmp/fundi_known_hosts'
rssh() {
  local remote_cmd="$*"
  export FUNDI_REMOTE_CMD="$remote_cmd"
  expect <<'EXPECT'
set timeout 120
log_user 1
set escaped [string map [list ' '\'' ] $env(FUNDI_REMOTE_CMD)]
set remote_command "bash -lc '$escaped'"
set argv [list ssh -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=/tmp/fundi_known_hosts vigou0c5@199.79.62.31 $remote_command]
spawn {*}$argv
expect {
  -re "(?i)password:" { log_user 0; send -- "$env(CPANEL_PASS)\r"; log_user 1; exp_continue }
  -re "(?i)are you sure" { send -- "yes\r"; exp_continue }
  eof
}
catch wait result
exit [lindex $result 3]
EXPECT
}
rscp_to() {
  local src="$1"
  local dst="$2"
  expect <<EXPECT
set timeout 300
log_user 1
set argv [list scp -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=/tmp/fundi_known_hosts -- "$src" "vigou0c5@199.79.62.31:$dst"]
spawn {*}$argv
expect {
  -re "(?i)password:" { log_user 0; send -- "\$env(CPANEL_PASS)\r"; log_user 1; exp_continue }
  -re "(?i)are you sure" { send -- "yes\r"; exp_continue }
  eof
}
catch wait result
exit [lindex \$result 3]
EXPECT
}
