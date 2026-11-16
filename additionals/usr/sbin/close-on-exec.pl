#!/usr/bin/perl -w

use English;
use warnings;

use POSIX;

die("No hay programa a ejecutar") unless @ARGV > 0;

my @l = </proc/self/fd/*>; 
foreach $s (@l) {
	if ( -e $s ) {
		my $base = substr($s, 14);
		if (!($base eq '0' || $base eq '1' || $base eq '2')) {
			#print "Se cierra descriptor $base ...\n";
			my $r = POSIX::close($base);
			#die("POSIX::close($base) - $!") unless defined($r);
		}
	}
}
POSIX::setsid();

# Run the program directly with its argument vector: joining the arguments
# into one string made Perl hand it to /bin/sh, so any ";", "$( )" or quote
# in an argument (helpers get them from the web GUI) ran as a shell command.
$ENV{'LC_MESSAGES'} = 'C';
exec { $ARGV[0] } @ARGV or die("cannot execute $ARGV[0]: $!\n");
